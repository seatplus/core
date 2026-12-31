<?php

use Symfony\Component\Finder\Finder;

const COMPONENT_LIBRARY = 'resources/js/Shared/Layout/';

const TAG_PATTERN = '~<!--(?<comment>.*?)-->|<(?<name>[a-zA-Z][\w.-]*)(?<attributes>(?:"[^"]*"|\'[^\']*\'|[^>"\'])*)>~s';

// Shrinks with every converted file. A new file belongs here only while it waits for its conversion.
const FILES_WITH_HAND_BUILT_ELEMENTS = [
    'resources/js/Pages/AccessControl/CreateRole.vue',
    'resources/js/Pages/AccessControl/RoleHub.vue',
    'resources/js/Pages/Auth/Login.vue',
    'resources/js/Pages/Character/Assets.vue',
    'resources/js/Pages/Character/Contact/Index.vue',
    'resources/js/Pages/Character/Skill/Index.vue',
    'resources/js/Pages/Configuration/ManualLocations/ManualLocationComponent.vue',
    'resources/js/Pages/Configuration/Schedules/SchedulesDetails.vue',
    'resources/js/Pages/Configuration/Scopes/ScopeSettings.vue',
    'resources/js/Pages/Configuration/Settings.vue',
    'resources/js/Pages/Dashboard/Enlistment.vue',
    'resources/js/Pages/Employment/ObservationComponent.vue',
    'resources/js/Pages/Onboarding/Introduction.vue',
    'resources/js/Pages/Onboarding/OnboardingPanel.vue',
    'resources/js/Pages/Recruitment/Portal/PostingCard.vue',
    'resources/js/Shared/Components/AccessControl/EntitySummary.vue',
    'resources/js/Shared/Components/AccessControl/RoleApplicationsSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleCard.vue',
    'resources/js/Shared/Components/AccessControl/RoleConfigSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleMembersSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleModeratorsSection.vue',
    'resources/js/Shared/Components/AccessControl/RoleOverviewSection.vue',
    'resources/js/Shared/Components/AccessControl/UserPicker.vue',
    'resources/js/Shared/Components/AccessControl/fields/JoinMethodField.vue',
    'resources/js/Shared/Components/AccessControl/fields/NameField.vue',
    'resources/js/Shared/Components/AccessControl/fields/PermissionsField.vue',
    'resources/js/Shared/Components/Assets/AddManualLocationModal.vue',
    'resources/js/Shared/Components/Assets/AssetContentsLink.vue',
    'resources/js/Shared/Components/Assets/AssetFilterFields.vue',
    'resources/js/Shared/Components/Assets/LocationComponent.vue',
    'resources/js/Shared/Components/Autosuggest.vue',
    'resources/js/Shared/Components/CharacterInspection/TabComponent.vue',
    'resources/js/Shared/Components/CharacterInspection/Tabs/LogTab.vue',
    'resources/js/Shared/Components/Contracts/ExpandContractComponent.vue',
    'resources/js/Shared/Components/DeferredContent.vue',
    'resources/js/Shared/Components/EsiAutosuggest.vue',
    'resources/js/Shared/Components/Mails/MailRepresentation.vue',
    'resources/js/Shared/Components/Mails/MobileMailList.vue',
    'resources/js/Shared/Components/SlideOver/DispatchEntityList.vue',
    'resources/js/Shared/Components/SlideOver/DispatchUpdate.vue',
    'resources/js/Shared/Components/SlideOver/DispatchableEntry.vue',
    'resources/js/Shared/Components/SlideOver/EntitySelectionButton.vue',
    'resources/js/Shared/Components/SlideOver/SelectionEntity.vue',
    'resources/js/Shared/Components/Wallet/Journal/WalletJournalRowComponent.vue',
    'resources/js/Shared/Components/Wallet/Transaction/WalletTransactionRowComponent.vue',
    'resources/js/Shared/Components/Wallet/WalletFilter.vue',
    'resources/js/Shared/Modals/WithDismissButtonModal.vue',
    'resources/js/Shared/SidebarLayout/DarkSidebar.vue',
    'resources/js/Shared/SidebarLayout/ImpersonatingBanner.vue',
    'resources/js/Shared/SidebarLayout/RequiredScopesWarning.vue',
    'resources/js/Shared/Toasts/Toast.vue',
];

// Heroicons has neither a placeholder for a missing EVE image nor a loading spinner.
const FILES_WITH_JUSTIFIED_SVG = [
    'resources/js/Shared/EveImage.vue',
    'resources/js/Shared/Layout/LoadingSpinner.vue',
];

// Shrinks with every converted file, like the list above.
const FILES_WITH_INLINE_SVG = [
    'resources/js/Pages/Configuration/Settings.vue',
    'resources/js/Shared/Components/AccessControl/WizardSteps.vue',
    'resources/js/Shared/Components/Assets/AssetsComponent.vue',
    'resources/js/Shared/Components/CharacterInspection/UpdateCharacterComponent.vue',
    'resources/js/Shared/Components/Wallet/Journal/WalletJournalRowComponent.vue',
    'resources/js/Shared/Components/Wallet/Transaction/WalletTransactionRowComponent.vue',
];

/** Names the block that replaces the element, or returns null if it is not hand-built. */
function libraryBlockFor(string $name, string $attributes): ?string
{
    return match (true) {
        $name === 'button' => 'Button, IconButton or ListRow',
        in_array($name, ['Link', 'component'], true) && preg_match('~\sas="button"|:is="[^"]*\'button\'~', $attributes) === 1 => 'Button',
        in_array($name, ['a', 'Link'], true) && preg_match('~(?<![\w:-])(?:bg-(?:accent|danger)-solid|shadow-xs)(?![\w-])~', $attributes) === 1 => 'Button',
        $name === 'input' && preg_match('~\stype="hidden"~', $attributes) === 1 => null,
        $name === 'input' && preg_match('~\stype="(?:checkbox|radio)"~', $attributes) === 1 => 'ChoiceField',
        $name === 'input' => 'TextField',
        $name === 'select' => 'SelectField',
        $name === 'textarea' => 'TextareaField',
        preg_match('~(?<![\w:-])bg-surface-raised(?![\w/-])~', $attributes) === 1
            && preg_match('~(?<![\w:-])shadow-sm(?![\w-])~', $attributes) === 1 => 'Card, CardWithHeader or LeftAligned',
        default => null,
    };
}

/**
 * Finds what a page builds by hand. The comment "hand-built: <reason>" directly before an element allows it.
 *
 * @return list<string>
 */
function handBuiltElements(string $code): array
{
    // The scripts of a component contain no markup, but comparisons that look like tags.
    $markup = preg_replace_callback(
        '~<(script|style)\b.*?</\1>~s',
        fn (array $match): string => str_repeat("\n", substr_count($match[0], "\n")),
        $code,
    );
    preg_match_all(TAG_PATTERN, $markup, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

    $elements = [];
    $exceptionLine = null;
    $exceptionEnd = null;

    foreach ($tags as $tag) {
        [$text, $offset] = $tag[0];
        $line = substr_count($markup, "\n", 0, $offset) + 1;
        $isDirectlyAfterException = $exceptionEnd !== null
            && trim(substr($markup, $exceptionEnd, $offset - $exceptionEnd)) === '';
        $block = $tag['name'][0] === null ? null : libraryBlockFor($tag['name'][0], $tag['attributes'][0]);

        if ($exceptionLine !== null && ! ($block !== null && $isDirectlyAfterException)) {
            $elements[] = "{$exceptionLine}: the comment \"hand-built\" allows nothing, remove it";
        }

        if ($block !== null && ! $isDirectlyAfterException) {
            $elements[] = "{$line}: <{$tag['name'][0]}> is built by hand, use {$block}";
        }

        $isException = preg_match('~^\s*hand-built\b~', $tag['comment'][0] ?? '') === 1;
        $exceptionLine = null;
        $exceptionEnd = null;

        if ($isException && preg_match('~^\s*hand-built:\s*\S~', $tag['comment'][0]) !== 1) {
            $elements[] = "{$line}: the comment \"hand-built\" needs a reason";
        }

        if ($isException) {
            $exceptionLine = $line;
            $exceptionEnd = $offset + strlen($text);
        }
    }

    if ($exceptionLine !== null) {
        $elements[] = "{$exceptionLine}: the comment \"hand-built\" allows nothing, remove it";
    }

    return $elements;
}

/** @return list<string> the lines of the icon buttons without a label */
function iconButtonsWithoutLabel(string $code): array
{
    preg_match_all(TAG_PATTERN, $code, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

    return collect($tags)
        ->filter(fn (array $tag): bool => $tag['name'][0] === 'IconButton'
            && preg_match('~\s(?:v-bind)?:?label="(?!\s*"|\s*\'\s*\'\s*")~', $tag['attributes'][0]) !== 1)
        ->map(fn (array $tag): string => (string) (substr_count($code, "\n", 0, $tag[0][1]) + 1))
        ->values()
        ->all();
}

/** @return array<string, string> the code of every component by its path */
function vueFiles(): array
{
    $files = Finder::create()->files()->in(resource_path('js'))->name('*.vue')->sortByName();

    return collect($files)
        ->mapWithKeys(fn (SplFileInfo $file): array => [
            str_replace(base_path().'/', '', $file->getPathname()) => file_get_contents($file->getPathname()),
        ])
        ->all();
}

/**
 * @param  array<string, list<string>>  $elementsByFile
 * @param  list<string>  $openFiles
 * @return list<string>
 */
function componentLibraryProblems(array $elementsByFile, array $openFiles): array
{
    $problems = [];

    foreach (array_diff_key($elementsByFile, array_flip($openFiles)) as $file => $elements) {
        foreach ($elements as $element) {
            $problems[] = "{$file}:{$element}";
        }
    }

    foreach ($openFiles as $file) {
        if (($elementsByFile[$file] ?? []) === []) {
            $problems[] = "{$file} builds nothing by hand or is gone, remove it from FILES_WITH_HAND_BUILT_ELEMENTS";
        }
    }

    return $problems;
}

it('builds buttons, form fields and cards with the shared components', function () {
    $elementsByFile = collect(vueFiles())
        ->reject(fn (string $code, string $file): bool => str_starts_with($file, COMPONENT_LIBRARY))
        ->map(fn (string $code): array => handBuiltElements($code))
        ->all();
    $problems = componentLibraryProblems($elementsByFile, FILES_WITH_HAND_BUILT_ELEMENTS);

    expect($elementsByFile)->not->toBeEmpty()
        ->and($problems)->toBeEmpty(implode("\n", $problems));
});

it('names every icon button', function () {
    $lines = collect(vueFiles())->map(fn (string $code): array => iconButtonsWithoutLabel($code))->filter()->all();

    expect($lines)->toBe([]);
});

it('takes every icon from Heroicons', function () {
    $files = collect(vueFiles())->filter(fn (string $code): bool => str_contains($code, '<svg'))->keys()->all();
    $allowedFiles = [...FILES_WITH_JUSTIFIED_SVG, ...FILES_WITH_INLINE_SVG];
    $newFiles = array_diff($files, $allowedFiles);
    $finishedFiles = array_diff($allowedFiles, $files);

    expect($newFiles)->toBeEmpty('Use @heroicons/vue or LoadingSpinner in: '.implode(', ', $newFiles))
        ->and($finishedFiles)->toBeEmpty('Remove from the lists of files with an <svg>: '.implode(', ', $finishedFiles));
});

it('detects an icon button without a label', function () {
    $code = <<<'VUE'
        <IconButton :icon="XMarkIcon" />
        <IconButton :icon="XMarkIcon" label="" />
        <IconButton :icon="XMarkIcon" :label="''" />
        <IconButton :icon="XMarkIcon" data-label="Close" />
        <IconButton :icon="XMarkIcon" label="Close" />
        <IconButton :icon="XMarkIcon" :label="trans('Close')" />
        VUE;

    expect(iconButtonsWithoutLabel($code))->toBe(['1', '2', '3', '4']);
});

it('detects an element that is built by hand', function (string $element, string $name, string $block) {
    expect(handBuiltElements("<div>\n  {$element}\n</div>"))->toBe(["2: <{$name}> is built by hand, use {$block}"]);
})->with([
    'button' => ['<button type="button">Save</button>', 'button', 'Button, IconButton or ListRow'],
    'button after an arrow function' => ['<p @click="() => close()" /><button>Save</button>', 'button', 'Button, IconButton or ListRow'],
    'link that renders a button' => ['<Link as="button" href="/">Save</Link>', 'Link', 'Button'],
    'dynamic button' => ['<component :is="\'button\'">Save</component>', 'component', 'Button'],
    'button or link' => ['<component :is="url ? \'a\' : \'button\'">Save</component>', 'component', 'Button'],
    'link that looks like a primary button' => ['<a class="rounded-md bg-accent-solid px-4">Sign in</a>', 'a', 'Button'],
    'link that looks like a secondary button' => ['<Link class="rounded-md shadow-xs px-4">Leave</Link>', 'Link', 'Button'],
    'text input' => ['<input v-model="name" type="text">', 'input', 'TextField'],
    'input without a type' => ['<input v-model="name">', 'input', 'TextField'],
    'checkbox' => ['<input v-model="ids" type="checkbox">', 'input', 'ChoiceField'],
    'radio button' => ['<input v-model="type" type="radio">', 'input', 'ChoiceField'],
    'select' => ['<select v-model="job" />', 'select', 'SelectField'],
    'textarea' => ['<textarea v-model="comment" />', 'textarea', 'TextareaField'],
    'card' => ['<div class="rounded-lg bg-surface-raised p-4 shadow-sm">', 'div', 'Card, CardWithHeader or LeftAligned'],
    'card in another order' => ['<section class="shadow-sm bg-surface-raised">', 'section', 'Card, CardWithHeader or LeftAligned'],
    'card in a binding' => ['<ul :class="[\'bg-surface-raised shadow-sm\', { even }]">', 'ul', 'Card, CardWithHeader or LeftAligned'],
]);

it('accepts everything else', function (string $code) {
    expect(handBuiltElements($code))->toBe([]);
})->with([
    'shared components' => '<Card><Button>Save</Button><TextField label="Name" /></Card>',
    'hidden input' => '<input type="hidden" name="token">',
    'text link' => '<a class="text-accent" href="/">Home</a>',
    'zebra row' => '<li :class="even ? \'bg-surface-muted\' : \'bg-surface-raised\'">',
    'popover' => '<div class="rounded-md bg-surface-overlay shadow-lg">',
    'script' => "<script setup>\nconst tag = '<button>';\n</script>",
    'commented out' => '<!-- <button>Save</button> -->',
]);

it('allows an element with a reason', function () {
    expect(handBuiltElements("<li>\n  <!-- hand-built: the switch is a block of its own -->\n  <button role=\"switch\" />\n</li>"))->toBe([]);
});

it('rejects an exception that is not justified', function (string $code, array $elements) {
    expect(handBuiltElements($code))->toBe($elements);
})->with([
    'no reason' => ["<!-- hand-built -->\n<button />", ['1: the comment "hand-built" needs a reason']],
    'empty reason' => ["<!-- hand-built: -->\n<button />", ['1: the comment "hand-built" needs a reason']],
    'nothing to allow' => ["<!-- hand-built: whole row -->\n<Button />", ['1: the comment "hand-built" allows nothing, remove it']],
    'last in the file' => ['<!-- hand-built: whole row -->', ['1: the comment "hand-built" allows nothing, remove it']],
    'second element' => ["<!-- hand-built: whole row -->\n<button /><button />", ['2: <button> is built by hand, use Button, IconButton or ListRow']],
    'element that is not next' => ["<!-- hand-built: whole row -->\n<li>\n<button />", [
        '1: the comment "hand-built" allows nothing, remove it',
        '3: <button> is built by hand, use Button, IconButton or ListRow',
    ]],
]);

it('lets the list of files with hand-built elements only shrink', function (array $elementsByFile, array $openFiles, array $problems) {
    expect(componentLibraryProblems($elementsByFile, $openFiles))->toBe($problems);
})->with([
    'violation in a listed file' => [['A.vue' => ['3: <button>']], ['A.vue'], []],
    'violation in an unlisted file' => [['A.vue' => ['3: <button>']], [], ['A.vue:3: <button>']],
    'clean unlisted file' => [['A.vue' => []], [], []],
    'clean listed file' => [['A.vue' => []], ['A.vue'], ['A.vue builds nothing by hand or is gone, remove it from FILES_WITH_HAND_BUILT_ELEMENTS']],
    'listed file that is gone' => [[], ['A.vue'], ['A.vue builds nothing by hand or is gone, remove it from FILES_WITH_HAND_BUILT_ELEMENTS']],
]);
