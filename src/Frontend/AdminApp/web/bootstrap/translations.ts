// Must stay the first import of index.tsx: core/ reads texts while its files load.
import { __, _n, sprintf } from '@wordpress/i18n';
import { setTranslator } from '@core/i18n';

setTranslator({ __, _n, sprintf });
