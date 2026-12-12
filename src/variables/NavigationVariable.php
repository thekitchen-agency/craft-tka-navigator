<?php

namespace thekitchenagency\crafttkanavigation\variables;

use thekitchenagency\crafttkanavigation\elements\Navigation;

class NavigationVariable
{
    /**
     * Get a navigation by its handle.
     *
     * @param string $handle
     * @param int|null $siteId
     * @return Navigation|null
     */
    public function get(string $handle, ?int $siteId = null): ?Navigation
    {
        $query = Navigation::find()->handle($handle);
        if ($siteId !== null) {
            $query->siteId($siteId);
        }
        return $query->one();
    }

    /**
     * Get resolved nodes for a navigation by its handle.
     *
     * @param string $handle
     * @param int|null $siteId
     * @return array
     */
    public function getNodes(string $handle, ?int $siteId = null): array
    {
        $navigation = $this->get($handle, $siteId);
        return $navigation ? $navigation->getResolvedNodes() : [];
    }

    /**
     * Get all navigations.
     *
     * @param int|null $siteId
     * @return Navigation[]
     */
    public function all(?int $siteId = null): array
    {
        $query = Navigation::find();
        if ($siteId !== null) {
            $query->siteId($siteId);
        }
        /** @var Navigation[] $results */
        $results = $query->all();
        return $results;
    }
}
