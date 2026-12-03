import {createApp,h} from 'vue';
import {createInertiaApp} from '@inertiajs/vue3';
import 'bootstrap/dist/css/bootstrap.min.css';
import '../css/app.css';
import '../css/status-badges.css';
const pages=import.meta.glob('./Pages/*.vue');
createInertiaApp({
    id:'inertia-app',title:title=>`${title} | KNW Admission`,
    resolve:name=>pages[`./Pages/${name}.vue`](),
    setup:({el,App,props,plugin})=>createApp({render:()=>h(App,props)}).use(plugin).mount(el),
    progress:{color:'#0c8b60'},
});
