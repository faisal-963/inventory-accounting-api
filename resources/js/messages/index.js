import kit from '../kit/messages.js';
import ar from './ar.js';
import en from './en.js';

/** The kit's shared texts plus this project's own; a project text wins over the kit's. */
export const messages = {
    en: { ...en, kit: { ...kit.en, ...en.kit } },
    ar: { ...ar, kit: { ...kit.ar, ...ar.kit } },
};
