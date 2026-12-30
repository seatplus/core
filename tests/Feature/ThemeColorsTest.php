<?php

use Symfony\Component\Finder\Finder;

const FIXED_COLOR_PATTERN = <<<'REGEX'
    ~(?<![\w$/-])
    (?:[^\s"'`]+:)?
    !?
    (?:bg|text|text-shadow|border(?:-(?:[trblxyse]|bs|be))?|divide|ring|ring-offset|inset-ring|outline|fill|stroke|from|via|to|placeholder|shadow|inset-shadow|drop-shadow|accent|caret|decoration)
    -(?:white|black|(?:slate|gray|zinc|neutral|stone|mauve|olive|mist|taupe|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)(?:-\d+)?)
    (?:/(?:[\d.]+|\[[^\]\s]+\]|\([^)\s]+\)))?
    !?
    (?![\w-])
    |-\[(?:\#[\da-f]{3,8}|(?:rgb|hsl|oklch|oklab)a?\()[^\]\s]*\]
    |--color-(?:white|black|(?:slate|gray|zinc|neutral|stone|mauve|olive|mist|taupe|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d+)~x
    REGEX;

// Pages that still wait for the semantic colours. This list may only shrink.
const FILES_WITH_FIXED_COLORS = [
    'resources/js/Pages/AccessControl/CreateRole.vue',
    'resources/js/Pages/AccessControl/RoleHub.vue',
    'resources/js/Pages/AccessControl/RoleHubIndex.vue',
    'resources/js/Pages/Auth/Login.vue',
    'resources/js/Pages/Auth/MissingRequiredScopes.vue',
    'resources/js/Pages/Character/Assets.vue',
    'resources/js/Pages/Character/Contact/Index.vue',
    'resources/js/Pages/Character/ItemDetails.vue',
    'resources/js/Pages/Character/Skill/Index.vue',
    'resources/js/Pages/Configuration/Commands.vue',
    'resources/js/Pages/Configuration/HorizonStats.vue',
    'resources/js/Pages/Configuration/ManualLocations/ManualLocation.vue',
    'resources/js/Pages/Configuration/ManualLocations/ManualLocationComponent.vue',
    'resources/js/Pages/Configuration/Performance/Overview.vue',
    'resources/js/Pages/Configuration/Schedules/SchedulesCreate.vue',
    'resources/js/Pages/Configuration/Schedules/SchedulesDetails.vue',
    'resources/js/Pages/Configuration/Schedules/SchedulesIndex.vue',
    'resources/js/Pages/Configuration/Scopes/CharacterScopes.vue',
    'resources/js/Pages/Configuration/Scopes/CorporationScopes.vue',
    'resources/js/Pages/Configuration/Scopes/OverviewScopeSettings.vue',
    'resources/js/Pages/Configuration/Scopes/ScopeSettings.vue',
    'resources/js/Pages/Configuration/Scopes/ScopeToggle.vue',
    'resources/js/Pages/Configuration/Settings.vue',
    'resources/js/Pages/Configuration/UserList.vue',
    'resources/js/Pages/Configuration/UserListElement.vue',
    'resources/js/Pages/Corporation/MemberTracking/MemberTrackingComponent.vue',
    'resources/js/Pages/Corporation/MemberTracking/MemberTrackingListElement.vue',
    'resources/js/Pages/Corporation/MemberTracking/MemberTrackingListElementForSmallDevices.vue',
    'resources/js/Pages/Dashboard/CharacterApplication.vue',
    'resources/js/Pages/Dashboard/Characters.vue',
    'resources/js/Pages/Dashboard/Enlistment.vue',
    'resources/js/Pages/Dashboard/PendingCharacter.vue',
    'resources/js/Pages/Employment/Index.vue',
    'resources/js/Pages/Employment/Inspect.vue',
    'resources/js/Pages/Employment/ObservationComponent.vue',
    'resources/js/Pages/EnableEsiSearch.vue',
    'resources/js/Pages/Error.vue',
    'resources/js/Pages/Onboarding/AddCharacters.vue',
    'resources/js/Pages/Onboarding/Index.vue',
    'resources/js/Pages/Onboarding/Introduction.vue',
    'resources/js/Pages/Onboarding/OnboardingEnlistment.vue',
    'resources/js/Pages/Recruitment/Manage/Index.vue',
    'resources/js/Pages/Recruitment/Manage/ManagePostingCard.vue',
    'resources/js/Pages/Recruitment/Portal/Index.vue',
    'resources/js/Pages/Recruitment/Portal/PostingCard.vue',
    'resources/js/Pages/Recruitment/Review/Application.vue',
    'resources/js/Pages/Recruitment/Reviews/Index.vue',
    'resources/js/Shared/Components/AccessControl/AppliesToGroup.vue',
    'resources/js/Shared/Components/AccessControl/EntityChip.vue',
    'resources/js/Shared/Components/AccessControl/EntitySummary.vue',
    'resources/js/Shared/Components/AccessControl/MemberRow.vue',
    'resources/js/Shared/Components/AccessControl/RoleApplicationsSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleCard.vue',
    'resources/js/Shared/Components/AccessControl/RoleConfigSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleMembersSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleModeratorsSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleOverviewSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleTypeBadge.vue',
    'resources/js/Shared/Components/AccessControl/UserPicker.vue',
    'resources/js/Shared/Components/AccessControl/WizardSteps.vue',
    'resources/js/Shared/Components/AccessControl/fields/AppliesToField.vue',
    'resources/js/Shared/Components/AccessControl/fields/EligibilityField.vue',
    'resources/js/Shared/Components/AccessControl/fields/JoinMethodField.vue',
    'resources/js/Shared/Components/AccessControl/fields/NameField.vue',
    'resources/js/Shared/Components/AccessControl/fields/PermissionsField.vue',
    'resources/js/Shared/Components/Assets/AddManualLocationModal.vue',
    'resources/js/Shared/Components/Assets/AssetContentsLink.vue',
    'resources/js/Shared/Components/Assets/AssetsComponent.vue',
    'resources/js/Shared/Components/Assets/CompactAssetListComponent.vue',
    'resources/js/Shared/Components/Assets/CompactAssetListTemplate.vue',
    'resources/js/Shared/Components/Assets/ItemList.vue',
    'resources/js/Shared/Components/Assets/LocationComponent.vue',
    'resources/js/Shared/Components/Assets/WideAssetListComponent.vue',
    'resources/js/Shared/Components/Autosuggest.vue',
    'resources/js/Shared/Components/Character/CorporationHistoryComponent.vue',
    'resources/js/Shared/Components/CharacterInspection/TabComponent.vue',
    'resources/js/Shared/Components/CharacterInspection/Tabs/LogTab.vue',
    'resources/js/Shared/Components/CharacterInspection/UpdateCharacterComponent.vue',
    'resources/js/Shared/Components/ComboboxMultiselect.vue',
    'resources/js/Shared/Components/Contacts/CharacterContactsComponent.vue',
    'resources/js/Shared/Components/Contacts/CharacterContactsRowComponent.vue',
    'resources/js/Shared/Components/Contracts/Cells/ContractTypeComponent.vue',
    'resources/js/Shared/Components/Contracts/Cells/DetailsComponent.vue',
    'resources/js/Shared/Components/Contracts/ContractComponent.vue',
    'resources/js/Shared/Components/Contracts/ContractDetailsComponent.vue',
    'resources/js/Shared/Components/Contracts/ContractRowComponent.vue',
    'resources/js/Shared/Components/Contracts/ExpandContractComponent.vue',
    'resources/js/Shared/Components/EsiAutosuggest.vue',
    'resources/js/Shared/Components/LocationSlot.vue',
    'resources/js/Shared/Components/Mails/DesktopMailList.vue',
    'resources/js/Shared/Components/Mails/MailRepresentation.vue',
    'resources/js/Shared/Components/Mails/MobileMailList.vue',
    'resources/js/Shared/Components/SelectComponent.vue',
    'resources/js/Shared/Components/Skills/SkillQueue.vue',
    'resources/js/Shared/Components/Skills/Skills.vue',
    'resources/js/Shared/Components/Skills/SkillsComponent.vue',
    'resources/js/Shared/Components/SlideOver/DispatchableEntry.vue',
    'resources/js/Shared/Components/SlideOver/EntitySelectionButton.vue',
    'resources/js/Shared/Components/SlideOver/SelectionEntity.vue',
    'resources/js/Shared/InputGroup.vue',
    'resources/js/Shared/Layout/AuthLayout/EmptyLayout.vue',
    'resources/js/Shared/Layout/Buttons/DismissibleButton.vue',
    'resources/js/Shared/Layout/Buttons/DismissibleEntityButton.vue',
    'resources/js/Shared/Layout/DataDisplay/LeftAligned.vue',
    'resources/js/Shared/Layout/DataDisplay/LeftAlignedData.vue',
    'resources/js/Shared/Layout/Forms/InputWithValidation.vue',
    'resources/js/Shared/Layout/RadioListWithDescription.vue',
    'resources/js/Shared/Layout/SimpleInlineList.vue',
    'resources/js/Shared/Layout/Table/StickyHeaderCell.vue',
    'resources/js/Shared/Layout/Table/StickyHeaderTable.vue',
    'resources/js/Shared/Layout/Table/StickyHeaderTableRow.vue',
    'resources/js/Shared/Layout/Tabs/BarWithUnderline.vue',
    'resources/js/Shared/Modals/Modal.vue',
    'resources/js/Shared/Modals/ModalWithFooter.vue',
    'resources/js/Shared/Modals/WithDismissButtonModal.vue',
    'resources/js/Shared/Pagination.vue',
    'resources/js/Shared/ResolveIdToName.vue',
    'resources/js/Shared/SeatPlusSelect.vue',
    'resources/js/Shared/SidebarLayout/DarkSidebar.vue',
    'resources/js/Shared/SidebarLayout/ImpersonatingBanner.vue',
    'resources/js/Shared/SidebarLayout/MultiColumnLayout.vue',
    'resources/js/Shared/SidebarLayout/RequiredScopesWarning.vue',
    'resources/js/Shared/SimpleToggle.vue',
    'resources/js/Shared/Toasts/Toast.vue',
    'resources/js/Shared/WideListElement.vue',
    'resources/js/Shared/WideLists.vue',
];

/** @return list<string> */
function fixedColors(string $code): array
{
    preg_match_all(FIXED_COLOR_PATTERN, $code, $matches, PREG_OFFSET_CAPTURE);

    return array_map(
        fn (array $match): string => (substr_count($code, "\n", 0, $match[1]) + 1).": {$match[0]}",
        $matches[0],
    );
}

/** @return array<string, list<string>> */
function fixedColorsByFile(): array
{
    $files = Finder::create()
        ->files()
        ->in(resource_path('js'))
        ->exclude(['actions', 'routes', 'wayfinder'])
        ->name(['*.vue', '*.js'])
        ->sortByName();

    return collect($files)
        ->mapWithKeys(fn (SplFileInfo $file): array => [
            str_replace(base_path().'/', '', $file->getPathname()) => fixedColors(file_get_contents($file->getPathname())),
        ])
        ->all();
}

/**
 * @param  array<string, list<string>>  $colorsByFile
 * @param  list<string>  $openFiles
 * @return list<string>
 */
function themeColorProblems(array $colorsByFile, array $openFiles): array
{
    $problems = [];

    foreach (array_diff_key($colorsByFile, array_flip($openFiles)) as $file => $colors) {
        foreach ($colors as $color) {
            $problems[] = "{$file}:{$color} is a fixed colour, use a token of resources/css/app.css";
        }
    }

    foreach ($openFiles as $file) {
        if (($colorsByFile[$file] ?? []) === []) {
            $problems[] = "{$file} has no fixed colours or is gone, remove it from FILES_WITH_FIXED_COLORS";
        }
    }

    return $problems;
}

it('uses the semantic colours in every converted file', function () {
    $colorsByFile = fixedColorsByFile();
    $problems = themeColorProblems($colorsByFile, FILES_WITH_FIXED_COLORS);

    expect($colorsByFile)->not->toBeEmpty()
        ->and($problems)->toBeEmpty(implode("\n", $problems));
});

it('detects a fixed colour', function (string $class) {
    expect(fixedColors("<div\n  class=\"flex {$class} p-4\">"))->toBe(["2: {$class}"]);
})->with([
    'bg-gray-100', 'text-red-600', 'border-gray-200', 'border-t-gray-200', 'border-x-gray-200', 'divide-gray-200',
    'ring-rose-500', 'ring-offset-gray-800', 'outline-blue-500', 'fill-gray-400', 'stroke-teal-500', 'from-sky-50',
    'via-sky-100', 'to-sky-200', 'placeholder-gray-400', 'shadow-gray-900', 'accent-indigo-600', 'caret-pink-500',
    'decoration-lime-500', 'text-gray-950',
    'white' => 'bg-white',
    'black' => 'text-black',
    'no shade' => 'ring-blue',
    'no shade in a variant' => 'focus:ring-indigo',
    'opacity' => 'bg-gray-500/75',
    'opacity of black' => 'ring-black/5',
    'arbitrary opacity' => 'bg-white/[0.08]',
    'variant' => 'hover:bg-gray-50',
    'dark variant' => 'dark:text-gray-100',
    'stacked variants' => 'dark:group-hover:text-white',
    'arbitrary variant' => '[&>li]:border-gray-200',
    'leading important' => '!text-white',
    'important after a variant' => 'sm:!text-white',
    'trailing important' => 'hover:text-gray-500!',
]);

it('detects a fixed colour outside the palette classes', function (string $code, string $color) {
    expect(fixedColors($code))->toBe(["1: {$color}"]);
})->with([
    'hex' => ['bg-[#fff]', '-[#fff]'],
    'function' => ['text-[rgb(0,0,0)]', '-[rgb(0,0,0)]'],
    'palette variable' => ['bg-(--color-gray-100)', '--color-gray-100'],
    'palette variable in a script' => ["'var(--color-white)'", '--color-white'],
]);

it('detects fixed colours in bindings and scripts', function () {
    expect(fixedColors("<p :class=\"[isOpen ? 'text-white' : 'hover:bg-gray-50', {'ring-blue': isOpen}]\" />\nconst color = `bg-red-500`;"))
        ->toBe(['1: text-white', '1: hover:bg-gray-50', '1: ring-blue', '2: bg-red-500']);
});

it('accepts everything else', function (string $class) {
    expect(fixedColors("<div class=\"{$class}\">"))->toBe([]);
})->with([
    'bg-surface', 'text-accent', 'bg-warning-surface', 'text-solid-content', 'bg-sidebar', 'hover:bg-accent-solid-hover',
    'ring-focus', 'border-line-strong', 'bg-surface/75',
    'text-sm', 'border-t', 'ring-2', 'shadow-xs', 'outline-hidden', 'text-current', 'bg-transparent',
    'token that starts like a palette' => 'bg-white-label',
    'CSS variable' => '--bg-white',
    'whitespace utility' => 'whitespace-nowrap',
]);

it('lets the list of open files only shrink', function (array $colorsByFile, array $openFiles, array $problems) {
    expect(themeColorProblems($colorsByFile, $openFiles))->toBe($problems);
})->with([
    'violation in a listed file' => [['A.vue' => ['3: bg-white']], ['A.vue'], []],
    'violation in an unlisted file' => [['A.vue' => ['3: bg-white']], [], ['A.vue:3: bg-white is a fixed colour, use a token of resources/css/app.css']],
    'clean unlisted file' => [['A.vue' => []], [], []],
    'clean listed file' => [['A.vue' => []], ['A.vue'], ['A.vue has no fixed colours or is gone, remove it from FILES_WITH_FIXED_COLORS']],
    'listed file that is gone' => [[], ['A.vue'], ['A.vue has no fixed colours or is gone, remove it from FILES_WITH_FIXED_COLORS']],
]);
