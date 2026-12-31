import { capitalize } from "lodash";
import { useTranslations } from "@/composables/useTranslations";

/** Translates the name of a scope group of the eveapi config; a plugin can add more. */
export function useScopeLabel() {
    const { trans } = useTranslations();

    return (group) => ({
        assets: trans("Assets"),
        title: trans("Title"),
        roles: trans("Roles"),
        contacts: trans("Contacts"),
        wallet: trans("Wallet"),
        contracts: trans("Contracts"),
        skills: trans("Skills"),
        mails: trans("Mails"),
        membertracking: trans("Membertracking"),
    }[group] ?? trans(capitalize(group)));
}
