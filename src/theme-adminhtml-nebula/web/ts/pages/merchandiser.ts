import '../styles/merchandiser.css';

import { registerMerchandiser } from '../components/catalog/merchandiser';
import { registerMerchandiserTab } from '../components/catalog/merchandiser-tab';

registerMerchandiser();
// The tab component ships in the same bundle: the category form loads this file
// too, and a second bundle for one small component would cost a request to save
// about 1 KB.
registerMerchandiserTab();
