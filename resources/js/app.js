import { createApp } from 'vue';
import App from './App.vue';
import { setMessages } from './kit/i18n';
import { messages } from './messages';
import router from './router';

setMessages(messages);

createApp(App).use(router).mount('#app');
