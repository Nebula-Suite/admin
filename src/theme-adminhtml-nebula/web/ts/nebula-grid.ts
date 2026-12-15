/**
 * Entry bundle for grid pages. Registers the `nebulaGrid` Alpine component and
 * the picker a `filter: "picker"` column renders inside it.
 * Must be loaded after nebula-core.js (which ships Alpine).
 */

import { registerGrid } from './grid';
import { registerGridFilterPicker } from './components/grid-filter-picker';

registerGrid();
registerGridFilterPicker();
