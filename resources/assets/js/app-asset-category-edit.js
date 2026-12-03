/**
 * Edit asset capacity category — thin entry over the shared engine.
 * Everything is editable until the capacity is used in a trip, then the name and the additional data only.
 */
'use strict';

import { initAssetCategoryForm } from './asset-category/form-core.js';

document.addEventListener('DOMContentLoaded', () => {
  initAssetCategoryForm({ mode: 'edit', id: window.assetCategoryEditId });
});
