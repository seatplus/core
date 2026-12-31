/**
 * Pure translation formatter: lookup + placeholder replacement + pluralization over a
 * translations object (the current-locale `translations` Inertia prop). Stateless — the
 * caller passes the bag, so it stays reactive to locale/page changes.
 *
 * Structure it reads (Translations::gather on the server, plus the JSON texts below '*'):
 *   { '*': { 'Saved.': 'Gespeichert.' }, 'web::': { auth: { login_welcome: '…' } }, validation: { required: '…' } }
 */
export default class I18n
{
    /**
     * Get and replace the string of the given key.
     *
     * @param  {object}  translations
     * @param  {string}  key
     * @param  {object}  replace
     * @return {string}
     */
    static trans(translations, key, replace = {})
    {
        return I18n._replace(I18n._line(translations, key), replace);
    }

    /**
     * Get and pluralize the strings of the given key.
     *
     * @param  {object}  translations
     * @param  {string}  key
     * @param  {number}  count
     * @param  {object}  replace
     * @return {string}
     */
    static trans_choice(translations, key, count = 1, replace = {})
    {
        return I18n._replace(I18n._choose(I18n._line(translations, key), count), { count, ...replace });
    }

    /**
     * Merge translation bags (e.g. the shared baseline + a page's own groups) at the
     * namespace level, combining their group sub-objects.
     *
     * @param  {...object}  bags
     * @return {object}
     */
    static merge(...bags)
    {
        let merged = {};

        for (let bag of bags) {
            for (let namespace in (bag || {})) {
                merged[namespace] = { ...(merged[namespace] || {}), ...bag[namespace] };
            }
        }

        return merged;
    }

    /**
     * Choose the plural form like Laravel's MessageSelector does for English and German.
     *
     * @param  {string}  line
     * @param  {number}  count
     * @return {string}
     */
    static _choose(line, count)
    {
        const segments = line.split('|');
        const match = segments.map((segment) => I18n._match(segment, count)).find((text) => text !== null);

        if (match !== undefined) {
            return match.trim();
        }

        const forms = segments.map((segment) => segment.replace(/^\s*[{[]\s*[-?\d|*,.]*\s*[}\]]/, ''));

        return forms[Math.abs(count) === 1 ? 0 : 1] ?? forms[0];
    }

    /**
     * The text of a form whose condition ({0}, [2,*]) matches the count.
     *
     * @param  {string}  segment
     * @param  {number}  count
     * @return {string|null}
     */
    static _match(segment, count)
    {
        const [, condition, text] = segment.match(/^\s*[{[]\s*([-?\d|*,.]*)\s*[}\]](.*)/s) ?? [];

        if (! condition) {
            return null;
        }

        const [from, to = from] = condition.split(',');
        const isInRange = (from === '*' || count >= Number(from)) && (to === '*' || count <= Number(to));

        return isInRange ? text : null;
    }

    /**
     * Replace the placeholders like Laravel: `:name`, `:Name` and `:NAME`, the longest name first.
     *
     * @param  {string}  line
     * @param  {object}  replace
     * @return {string}
     */
    static _replace(line, replace)
    {
        const values = {};

        for (const [name, value] of Object.entries(replace)) {
            const text = String(value ?? '');

            values[`:${name.charAt(0).toUpperCase()}${name.slice(1)}`] = text.charAt(0).toUpperCase() + text.slice(1);
            values[`:${name.toUpperCase()}`] = text.toUpperCase();
            values[`:${name}`] = text;
        }

        const placeholders = Object.keys(values).sort((a, b) => b.length - a.length);

        if (typeof line !== 'string' || placeholders.length === 0) {
            return line;
        }

        const pattern = placeholders.map((placeholder) => placeholder.replace(/[^\w:]/g, '\\$&')).join('|');

        return line.replace(new RegExp(pattern, 'g'), (placeholder) => values[placeholder]);
    }

    /**
     * Find a key as a text first, then by (namespaced) dot notation. A missing key is its own translation.
     *
     * @param  {object}  translations
     * @param  {string}  key
     * @return {string|object}
     */
    static _line(translations, key)
    {
        const texts = translations['*'] ?? {};

        if (Object.hasOwn(texts, key)) {
            return texts[key] || key;
        }

        const [name, namespace] = String(key).split('::', 2).reverse();
        const path = namespace === undefined ? name.split('.') : [`${namespace}::`, ...name.split('.')];

        return path.reduce((lines, part) => Object.hasOwn(Object(lines), part) ? lines[part] : null, translations) || key;
    }
}
