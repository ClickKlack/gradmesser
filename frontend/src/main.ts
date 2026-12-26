import { createApp } from 'vue';
import '@fontsource/source-sans-3/latin-400.css';
import '@fontsource/source-sans-3/latin-700.css';
import './styles/tokens.css';
import './styles/base.css';
import './styles/components.css';
import App from './App.vue';
import { router } from './router';

createApp(App).use(router).mount('#app');
