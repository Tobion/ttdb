import { startStimulusApp } from '@symfony/stimulus-bundle';
import { registerPlayerSelect } from './player_select.js';
import { registerTouchSelect } from './touch_select.js';

// Before the app starts: the autocomplete controllers dispatch their events on connect.
registerPlayerSelect();
registerTouchSelect();

const app = startStimulusApp();
// register any custom, 3rd party controllers here
// app.register('some_controller_name', SomeImportedController);
