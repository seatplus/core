import { useTranslations } from '@/composables/useTranslations';

/** The names of the `ref_type` values of a wallet journal. */
export function useWalletJournalTypes() {
    const { trans } = useTranslations();

    function typeName(refType) {
        const key = `web::wallet_journal.${refType}`;
        const name = trans(key);

        // ESI can add a type before it has a name here.
        return name === key ? refType.replaceAll('_', ' ') : name;
    }

    return { typeName };
}
