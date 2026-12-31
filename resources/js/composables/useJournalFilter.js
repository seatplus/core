import { computed, ref, toValue, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

/** The types of `ref_type[]=…`, or of `ref_type[0]=…`, which Laravel makes of it. */
function refTypesFromUrl(url) {
    const params = new URLSearchParams(url.split('?')[1] ?? '');

    return [...params]
        .filter(([key, refType]) => /^ref_type\[\d*\]$/.test(key) && refType !== '')
        .map(([, refType]) => refType);
}

/** The journal filter of a page that renders one `journal_{id}` scroll prop per character. */
export function useJournalFilter(characterIds) {
    const page = usePage();
    const selectedRefTypes = ref(refTypesFromUrl(page.url));
    let runningReload = null;

    const journalKeys = computed(() => toValue(characterIds).map((id) => `journal_${id}`));

    // The first load would otherwise arrive after the filtered rows and replace them.
    const areJournalsLoaded = computed(() => journalKeys.value.every((key) => page.props[key] !== undefined));

    // The ref_type filter is a page-level query param: reload only the journal
    // scroll props so <InfiniteScroll> resets to the filtered first page.
    function reloadJournals(refTypes) {
        // An older answer could otherwise arrive last and replace the newer rows.
        runningReload?.cancel();

        let cancelToken = null;

        router.reload({
            only: journalKeys.value,
            // reset: without it InfiniteScroll *merges* the filtered page onto the
            // existing rows instead of replacing them, so the filter looks ignored.
            reset: journalKeys.value,
            data: { ref_type: refTypes },
            // Back leaves the page instead of undoing one filter after the other.
            replace: true,
            preserveState: true,
            preserveScroll: true,
            onCancelToken: (token) => {
                cancelToken = token;
                runningReload = token;
            },
            onFinish: () => {
                if (runningReload === cancelToken) {
                    runningReload = null;
                }
            },
        });
    }

    const filter = computed({
        get: () => selectedRefTypes.value,
        set: (refTypes) => {
            selectedRefTypes.value = refTypes;
            reloadJournals(refTypes);
        },
    });

    // A reload that outlived the previous tab changes the URL after this filter was created.
    watch(() => page.url, (url) => {
        const refTypes = refTypesFromUrl(url);

        if (! runningReload && ! _.isEqual(refTypes, selectedRefTypes.value)) {
            selectedRefTypes.value = refTypes;
        }
    });

    return { filter, areJournalsLoaded };
}
