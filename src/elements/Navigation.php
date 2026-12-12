<?php

namespace thekitchenagency\crafttkanavigation\elements;

use Craft;
use craft\base\Element;
use craft\elements\Entry;
use craft\helpers\Db;
use craft\helpers\Html;
use thekitchenagency\crafttkanavigation\elements\db\NavigationQuery;
use yii\caching\TagDependency;

class Navigation extends Element
{
    public ?string $handle = null;
    public array|string|null $nodes = null;

    public static function displayName(): string
    {
        return Craft::t('tka-navigation', 'Navigation');
    }

    public static function pluralDisplayName(): string
    {
        return Craft::t('tka-navigation', 'Navigations');
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return true;
    }

    public static function find(): NavigationQuery
    {
        return new NavigationQuery(static::class);
    }

    protected static function defineTableAttributes(string $source = null): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'handle' => Craft::t('tka-navigation', 'Handle'),
            'dateCreated' => Craft::t('app', 'Date Created'),
        ];
    }

    protected static function defineDefaultTableAttributes(string $source = null): array
    {
        return ['title', 'handle', 'dateCreated'];
    }

    protected function attributeHtml(string $attribute): string
    {
        switch ($attribute) {
            case 'handle':
                return Html::encode($this->handle);
            default:
                return parent::attributeHtml($attribute);
        }
    }

    public function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['handle'], 'required'];
        $rules[] = [['handle'], 'string', 'max' => 255];
        $rules[] = [['handle'], function($attribute) {
            if (!$this->handle) {
                return;
            }
            $query = (new \craft\db\Query())
                ->from('{{%tka_navigations}}')
                ->where(['handle' => $this->handle]);
            if ($this->id) {
                $query->andWhere(['not', ['id' => $this->id]]);
            }
            if ($query->exists()) {
                $this->addError($attribute, Craft::t('tka-navigation', 'A navigation with the handle “{handle}” already exists.', [
                    'handle' => $this->handle,
                ]));
            }
        }];
        $rules[] = [['nodes'], function($attribute) {
            $settings = \thekitchenagency\crafttkanavigation\TKANavigator::getInstance()->getSettings();
            if ($settings->maxDepth > 0 && !empty($this->nodes)) {
                $depth = $this->_getNodesMaxDepth($this->nodes);
                if ($depth > $settings->maxDepth) {
                    $this->addError($attribute, Craft::t('tka-navigation', 'The navigation hierarchy exceeds the maximum allowed nesting depth of {max}.', [
                        'max' => $settings->maxDepth,
                    ]));
                }
            }
        }];
        return $rules;
    }

    public function afterSave(bool $isNew): void
    {
        // Save to tka_navigations
        Db::upsert('{{%tka_navigations}}', [
            'id' => $this->id,
            'handle' => $this->handle,
        ], [
            'handle' => $this->handle,
        ]);

        // Save to tka_navigations_sites
        $now = Db::prepareDateForDb(new \DateTime());
        $siteRowExists = (new \craft\db\Query())
            ->from('{{%tka_navigations_sites}}')
            ->where([
                'elementId' => $this->id,
                'siteId' => $this->siteId,
            ])
            ->exists();

        if ($this->propagating) {
            // During multi-site element propagation, only create an initial row if missing;
            // never overwrite an existing site's localized navigation nodes.
            if (!$siteRowExists) {
                Db::insert('{{%tka_navigations_sites}}', [
                    'elementId' => $this->id,
                    'siteId' => $this->siteId,
                    'nodes' => $this->nodes !== null ? json_encode($this->nodes) : json_encode([]),
                    'dateCreated' => $now,
                    'dateUpdated' => $now,
                    'uid' => \craft\helpers\StringHelper::UUID(),
                ]);
            }
        } else {
            $encodedNodes = json_encode($this->nodes ?? []);
            Db::upsert('{{%tka_navigations_sites}}', [
                'elementId' => $this->id,
                'siteId' => $this->siteId,
                'nodes' => $encodedNodes,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => \craft\helpers\StringHelper::UUID(),
            ], [
                'nodes' => $encodedNodes,
                'dateUpdated' => $now,
            ]);
        }

        // Clear resolved nodes cache
        $cache = Craft::$app->getCache();
        $cacheKey = 'tka-navigation:' . $this->id . ':' . $this->siteId;
        $cache->delete($cacheKey);
        TagDependency::invalidate($cache, 'tka-navigation:' . $this->id);

        parent::afterSave($isNew);
    }

    public function afterDelete(): void
    {
        $cache = Craft::$app->getCache();
        $cacheKey = 'tka-navigation:' . $this->id . ':' . $this->siteId;
        $cache->delete($cacheKey);
        TagDependency::invalidate($cache, 'tka-navigation:' . $this->id);
        parent::afterDelete();
    }

    /**
     * Resolve the nodes array into fully populated nodes with entry titles and resolved URLs.
     *
     * @return array
     */
    public function getResolvedNodes(): array
    {
        $nodes = is_string($this->nodes) ? (json_decode($this->nodes, true) ?: []) : ($this->nodes ?? []);
        if (empty($nodes)) {
            return [];
        }

        $settings = \thekitchenagency\crafttkanavigation\TKANavigator::getInstance()->getSettings();
        if ($settings->enableCache) {
            $cacheKey = 'tka-navigation:' . $this->id . ':' . $this->siteId;
            $cache = Craft::$app->getCache();
            $cached = $cache->get($cacheKey);
            if ($cached !== false) {
                return $cached;
            }

            $entryIds = $this->_extractEntryIds($nodes);
            $resolved = $this->_resolveNodes($nodes, $entryIds);
            $duration = $settings->cacheDuration ?: 0;
            $tags = ['tka-navigation', 'tka-navigation:' . $this->id];
            foreach ($entryIds as $entryId) {
                $tags[] = 'tka-nav-entry:' . $entryId;
            }
            $cache->set($cacheKey, $resolved, $duration, new TagDependency(['tags' => $tags]));
            return $resolved;
        }

        return $this->_resolveNodes($nodes);
    }

    private function _resolveNodes(array $nodes, ?array $entryIds = null): array
    {
        $entryIds = $entryIds ?? $this->_extractEntryIds($nodes);
        $entries = [];
        if (!empty($entryIds)) {
            $entriesList = Entry::find()->id($entryIds)->siteId($this->siteId)->all();
            foreach ($entriesList as $entry) {
                $entries[$entry->id] = $entry;
            }
        }

        return $this->_buildResolvedNodes($nodes, $entries);
    }

    private function _extractEntryIds(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            if (!empty($node['entryId'])) {
                $ids[] = (int)$node['entryId'];
            }
            if (!empty($node['children'])) {
                $ids = array_merge($ids, $this->_extractEntryIds($node['children']));
            }
        }
        return array_unique($ids);
    }

    private function _buildResolvedNodes(array $nodes, array $entries): array
    {
        $resolved = [];
        foreach ($nodes as $node) {
            $entry = isset($node['entryId']) && isset($entries[$node['entryId']]) ? $entries[$node['entryId']] : null;

            $type = $node['type'] ?? 'url';

            // Resolve URL
            $url = '';
            if ($type === 'entry' && $entry) {
                $url = $entry->getUrl();
            } elseif ($type === 'url' || $type === 'external') {
                $url = $node['url'] ?? '';
            } elseif ($type === 'anchor') {
                $entryUrl = $entry ? $entry->getUrl() : '';
                $anchor = $node['anchor'] ?? '';
                if ($anchor && strpos($anchor, '#') !== 0) {
                    $anchor = '#' . $anchor;
                }
                $url = $entryUrl . $anchor;
            }

            // Resolve Label
            $label = $node['customLabel'] ?? '';
            if (empty($label) && $entry) {
                $label = $entry->title;
            }
            if (empty($label)) {
                $label = $url;
            }

            $resolvedNode = [
                'type' => $type,
                'entryId' => $node['entryId'] ?? null,
                'entry' => $entry,
                'url' => $url,
                'label' => $label,
                'newTab' => !empty($node['newTab']),
                'cssClass' => $node['cssClass'] ?? '',
                'dataAttributes' => $this->_normalizeDataAttributes($node['dataAttributes'] ?? []),
                'children' => !empty($node['children']) ? $this->_buildResolvedNodes($node['children'], $entries) : [],
            ];

            $resolved[] = $resolvedNode;
        }
        return $resolved;
    }

    /**
     * Normalize raw dataAttributes into a sanitized associative array of `data-*` => value pairs.
     *
     * @param mixed $raw
     * @return array<string, string>
     */
    private function _normalizeDataAttributes(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $k => $item) {
            if (is_array($item)) {
                $key = trim((string)($item['key'] ?? ''));
                $value = (string)($item['value'] ?? '');
            } elseif (is_string($k)) {
                $key = trim($k);
                $value = is_scalar($item) ? (string)$item : '';
            } else {
                continue;
            }

            $key = preg_replace('/[^a-z0-9\-_:.]/', '', strtolower($key)) ?? '';
            if ($key === '' || $key === 'data-') {
                continue;
            }

            if (!str_starts_with($key, 'data-')) {
                $key = 'data-' . $key;
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * Recursively calculate the maximum depth of a nodes list.
     *
     * @param array $nodes
     * @param int $currentDepth
     * @return int
     */
    private function _getNodesMaxDepth(array $nodes, int $currentDepth = 1): int
    {
        $maxDepth = $currentDepth;
        foreach ($nodes as $node) {
            if (!empty($node['children'])) {
                $childDepth = $this->_getNodesMaxDepth($node['children'], $currentDepth + 1);
                if ($childDepth > $maxDepth) {
                    $maxDepth = $childDepth;
                }
            }
        }
        return $maxDepth;
    }
}
