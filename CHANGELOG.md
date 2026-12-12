# Release Notes for tka navigation

## 1.1.0 - 2026-12-12
- Added: Support for custom `data-*` HTML attributes per navigation node in both Slick Lean and Easy editor interfaces, resolved as `node.dataAttributes` (compatible with Twig's `attr()`).
- Added: `enableDataAttributes` plugin setting to toggle `data-*` attribute editing.
- Added: `craft.tkaNavigation.getNodes()` and `craft.tkaNavigation.all()` Twig variable helpers.
- Added: Unique `handle` validation in `Navigation::defineRules()` to prevent database constraint errors.
- Added: Validation error display for `title`, `handle`, and `nodes` (max depth) in both editor templates.
- Improved: Output cache invalidation using `TagDependency` so saving or deleting a referenced `Entry` automatically invalidates affected navigation caches.
- Fixed: Multi-site element propagation in `Navigation::afterSave()` no longer overwrites existing localized site nodes.
- Fixed: `NavigationQuery::afterPopulate()` now decodes `nodes` JSON cleanly instead of calling a nonexistent `Element::afterPopulate()`.
- Fixed: Bulk plain-text import for external URLs now respects the `defaultExternalNewTab` setting.

## 1.0.2
- Fixed: `MethodNotAllowedHttpException: Post request required` after deleting a navigation by using `actionInput` + `redirectInput('tka-navigation')` in `index.twig` and an explicit `'tka-navigation'` fallback in `NavigationController::actionDelete()`.

## 1.0.1
- Added: Settings option to toggle between editor interfaces ("Slick Lean" compact inline vs "Easy" sidebar inspector).
- Added: Two distinct visual workspace sub-templates (`_edit_slick.twig` and `_edit_easy.twig`) selectable dynamically via Control Panel configuration.
- Fixed: Resolved `forms` macro scope boundary issue within nested include templates.

## 1.0.0
- Initial release
