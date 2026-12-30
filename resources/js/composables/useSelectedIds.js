/** The ids of `character_ids[]=…`, or of `character_ids[0]=…`, which Laravel makes of it. */
export function selectedIdsFromUrl(url, type = 'character') {
    const params = new URLSearchParams(url.split('?')[1] ?? '');

    return [...params]
        .filter(([key]) => key.startsWith(`${type}_ids`))
        .map(([, id]) => parseInt(id))
        .filter(Number.isInteger);
}
