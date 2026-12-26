const PAGE_NAME = /^(?:([a-z0-9][\w.-]*\/[a-z0-9][\w.-]*)::)?([\w-]+(?:\/[\w-]+)*)$/;

export function pagePath(name) {
    const match = PAGE_NAME.exec(name);

    if (!match) {
        throw new Error(`Invalid page name: ${name}`);
    }

    const [, plugin, page] = match;

    return plugin ? `/vendor/${plugin}/resources/js/Pages/${page}.vue` : `./Pages/${page}.vue`;
}
