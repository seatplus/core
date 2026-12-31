import { existsSync } from "node:fs";
import globals from "globals";
import pluginJs from "@eslint/js";
import pluginVue from "eslint-plugin-vue";

const bareStrings = pluginVue.rules["no-bare-strings-in-template"];

const bareStringOptions = {
    // Punctuation, symbols and names that are the same in every language.
    allowlist: [
        "(", ")", ",", ".", "…", "&", "+", "-", "=", "*", "/", "#", "%", "!", "?", ":", "[", "]", "{", "}", "<", ">",
        "·", "•", "‐", "–", "—", "−", "|", "×", "SeAT plus", "Seat Plus", "ISK", "N/A",
    ],
    attributes: {
        "/.+/": [
            "title", "label", "legend", "description", "help", "placeholder", "alt",
            "aria-label", "aria-placeholder", "aria-roledescription", "aria-valuetext", "aria-description",
            "app-title", "page-title", "button-label", "secondary-label", "empty-text",
        ],
    },
};

// Files whose texts are not translated yet. The list only shrinks: a file without bare strings must leave it.
const filesWithBareStrings = [
    "resources/js/Pages/AccessControl/RoleHub.vue",
    "resources/js/Pages/Auth/Login.vue",
    "resources/js/Pages/Auth/MissingRequiredScopes.vue",
    "resources/js/Pages/Character/Assets.vue",
    "resources/js/Pages/Character/Mail/Index.vue",
    "resources/js/Pages/Configuration/Commands.vue",
    "resources/js/Pages/Configuration/HorizonStats.vue",
    "resources/js/Pages/Configuration/ManualLocations/ManualLocation.vue",
    "resources/js/Pages/Configuration/ManualLocations/ManualLocationComponent.vue",
    "resources/js/Pages/Configuration/Performance/Overview.vue",
    "resources/js/Pages/Configuration/Schedules/SchedulesCreate.vue",
    "resources/js/Pages/Configuration/Schedules/SchedulesDetails.vue",
    "resources/js/Pages/Configuration/Schedules/SchedulesIndex.vue",
    "resources/js/Pages/Configuration/Scopes/CharacterScopes.vue",
    "resources/js/Pages/Configuration/Scopes/CorporationScopes.vue",
    "resources/js/Pages/Configuration/Scopes/OverviewScopeSettings.vue",
    "resources/js/Pages/Configuration/Scopes/ScopeSettings.vue",
    "resources/js/Pages/Configuration/Settings.vue",
    "resources/js/Pages/Configuration/UserList.vue",
    "resources/js/Pages/Configuration/UserListElement.vue",
    "resources/js/Pages/Configuration/UserSettings.vue",
    "resources/js/Pages/Corporation/MemberTracking/MemberTrackingComponent.vue",
    "resources/js/Pages/Corporation/MemberTracking/MemberTrackingListElementForSmallDevices.vue",
    "resources/js/Pages/Dashboard/CharacterApplication.vue",
    "resources/js/Pages/Dashboard/Characters.vue",
    "resources/js/Pages/Dashboard/Enlistment.vue",
    "resources/js/Pages/Dashboard/PendingCharacter.vue",
    "resources/js/Pages/Employment/Index.vue",
    "resources/js/Pages/Employment/Inspect.vue",
    "resources/js/Pages/Employment/ObservationComponent.vue",
    "resources/js/Pages/EnableEsiSearch.vue",
    "resources/js/Pages/Error.vue",
    "resources/js/Pages/Onboarding/AddCharacters.vue",
    "resources/js/Pages/Onboarding/Index.vue",
    "resources/js/Pages/Onboarding/Introduction.vue",
    "resources/js/Pages/Onboarding/OnboardingEnlistment.vue",
    "resources/js/Pages/Recruitment/Manage/Index.vue",
    "resources/js/Pages/Recruitment/Manage/ManagePostingCard.vue",
    "resources/js/Pages/Recruitment/Portal/Index.vue",
    "resources/js/Pages/Recruitment/Portal/PostingCard.vue",
    "resources/js/Pages/Recruitment/Review/Application.vue",
    "resources/js/Pages/Recruitment/Reviews/Index.vue",
    "resources/js/Shared/Components/AccessControl/WizardSteps.vue",
    "resources/js/Shared/Components/Assets/AddManualLocationModal.vue",
    "resources/js/Shared/Components/Assets/AssetContentsLink.vue",
    "resources/js/Shared/Components/Assets/AssetFilterFields.vue",
    "resources/js/Shared/Components/Assets/AssetsComponent.vue",
    "resources/js/Shared/Components/Assets/CompactAssetListComponent.vue",
    "resources/js/Shared/Components/Assets/LocationComponent.vue",
    "resources/js/Shared/Components/Assets/WideAssetListComponent.vue",
    "resources/js/Shared/Components/Autosuggest.vue",
    "resources/js/Shared/Components/Character/CorporationHistoryComponent.vue",
    "resources/js/Shared/Components/CharacterInspection/TabComponent.vue",
    "resources/js/Shared/Components/CharacterInspection/Tabs/LogTab.vue",
    "resources/js/Shared/Components/CharacterInspection/UpdateCharacterComponent.vue",
    "resources/js/Shared/Components/Contacts/CharacterContactsComponent.vue",
    "resources/js/Shared/Components/Contacts/CharacterContactsRowComponent.vue",
    "resources/js/Shared/Components/Contracts/Cells/AssigneeComponent.vue",
    "resources/js/Shared/Components/Contracts/Cells/ContractParty.vue",
    "resources/js/Shared/Components/Contracts/Cells/IssuerComponent.vue",
    "resources/js/Shared/Components/Contracts/ContractComponent.vue",
    "resources/js/Shared/Components/Contracts/ContractDetailsComponent.vue",
    "resources/js/Shared/Components/Contracts/ExpandContractComponent.vue",
    "resources/js/Shared/Components/DeferredContent.vue",
    "resources/js/Shared/Components/EsiAutosuggest.vue",
    "resources/js/Shared/Components/LocationSlot.vue",
    "resources/js/Shared/Components/Mails/DesktopMailList.vue",
    "resources/js/Shared/Components/Mails/MailRepresentation.vue",
    "resources/js/Shared/Components/Mails/MobileMailList.vue",
    "resources/js/Shared/Components/SelectedEntity.vue",
    "resources/js/Shared/Components/Skills/SkillQueue.vue",
    "resources/js/Shared/Components/Skills/Skills.vue",
    "resources/js/Shared/Components/Skills/SkillsComponent.vue",
    "resources/js/Shared/Components/SlideOver/DispatchEntityList.vue",
    "resources/js/Shared/Components/SlideOver/DispatchUpdate.vue",
    "resources/js/Shared/Components/SlideOver/DispatchUpdateButton.vue",
    "resources/js/Shared/Components/SlideOver/EntitySelectionButton.vue",
    "resources/js/Shared/Components/ThemeSwitcher.vue",
    "resources/js/Shared/Components/Wallet/Journal/ExtendedWalletJournalRowComponent.vue",
    "resources/js/Shared/Components/Wallet/Journal/WalletJournalBalanceChart.vue",
    "resources/js/Shared/Components/Wallet/Journal/WalletJournalComponent.vue",
    "resources/js/Shared/Components/Wallet/Journal/WalletJournalRowComponent.vue",
    "resources/js/Shared/Components/Wallet/Transaction/ExtendedWalletTransactionRowComponent.vue",
    "resources/js/Shared/Components/Wallet/Transaction/WalletTransactionComponent.vue",
    "resources/js/Shared/Components/Wallet/Transaction/WalletTransactionRowComponent.vue",
    "resources/js/Shared/Components/Wallet/WalletFilter.vue",
    "resources/js/Shared/Layout/Buttons/DismissibleButton.vue",
    "resources/js/Shared/Layout/Buttons/DismissibleEntityButton.vue",
    "resources/js/Shared/Layout/PageHeader.vue",
    "resources/js/Shared/Layout/SlideOver.vue",
    "resources/js/Shared/Layout/Tabs/BarWithUnderline.vue",
    "resources/js/Shared/Modals/ModalWithFooter.vue",
    "resources/js/Shared/Modals/WithDismissButtonModal.vue",
    "resources/js/Shared/Pagination.vue",
    "resources/js/Shared/SeatPlusSelect.vue",
    "resources/js/Shared/SidebarLayout/DarkSidebar.vue",
    "resources/js/Shared/SidebarLayout/ImpersonatingBanner.vue",
    "resources/js/Shared/SidebarLayout/RequiredScopesWarning.vue",
    "resources/js/Shared/Toasts/Toast.vue",
];

const missingFiles = filesWithBareStrings.filter((file) => ! existsSync(new URL(file, import.meta.url)));

if (missingFiles.length > 0) {
    throw new Error(`Remove these missing files from filesWithBareStrings: ${missingFiles.join(", ")}`);
}

const staleListEntry = {
    meta: { schema: bareStrings.meta.schema, messages: { stale: "No bare strings left, remove this file from filesWithBareStrings." } },
    create(context) {
        let hasBareStrings = false;
        const visitor = bareStrings.create(Object.create(context, { report: { value: () => hasBareStrings = true } }));

        return {
            ...visitor,
            "Program:exit"(node) {
                visitor["Program:exit"]?.(node);

                if (! hasBareStrings) {
                    context.report({ loc: { line: 1, column: 0 }, messageId: "stale" });
                }
            },
        };
    },
};

export default [
    {
        languageOptions: {
            globals: {
                ...globals.browser,
                _: "readonly",
            },
        }},
    pluginJs.configs.recommended,
    ...pluginVue.configs["flat/recommended"],
    {
        rules: {
            // Page/single-file components here are routinely single-word (Inertia
            // page names, e.g. Members, Applicants) or intentionally named after a
            // domain concept that collides with an HTML element (Link, Time, Toast).
            // Renaming ~80 components + every reference is disproportionate and risky;
            // these two stylistic rules are off for this project.
            "vue/multi-word-component-names": "off",
            "vue/no-reserved-component-names": "off",
        },
    },
    {
        files: ["resources/js/**/*.vue"],
        rules: { "vue/no-bare-strings-in-template": ["error", bareStringOptions] },
    },
    // ESLint rejects an empty list of files.
    ...(filesWithBareStrings.length === 0 ? [] : [{
        files: filesWithBareStrings,
        plugins: { translations: { rules: { "stale-list-entry": staleListEntry } } },
        rules: {
            "vue/no-bare-strings-in-template": "off",
            "translations/stale-list-entry": ["error", bareStringOptions],
        },
    }]),
];
