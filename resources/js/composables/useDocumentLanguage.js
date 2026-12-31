import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** A switch of the language keeps the document, so `<html lang>` has to follow the page. */
export function useDocumentLanguage() {
    const page = usePage();

    watch(() => page.props?.locale, (locale) => {
        if (locale) {
            document.documentElement.lang = locale;
        }
    });
}
