import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import I18n from '@/i18n/I18n';

/**
 * Translation helper for `<script setup>` / Composition-API components.
 *
 * A key is either an English text (JSON translations) or a dotted key of the shared `translations`
 * baseline and the page's own `pageTranslations`. Lookups are reactive to locale and page changes.
 */
export function useTranslations() {
    const page = usePage();
    const translations = computed(() => ({
        ...I18n.merge(page.props.translations, page.props.pageTranslations),
        '*': page.props.jsonTranslations,
    }));

    return {
        trans: (key, replace = {}) => I18n.trans(translations.value, key, replace),
        trans_choice: (key, count = 1, replace = {}) => I18n.trans_choice(translations.value, key, count, replace),
    };
}
