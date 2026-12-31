import { existsSync } from "node:fs";
import globals from "globals";
import pluginJs from "@eslint/js";
import pluginVue from "eslint-plugin-vue";

const bareStrings = pluginVue.rules["no-bare-strings-in-template"];

const bareStringOptions = {
    // Punctuation, symbols and names that are the same in every language.
    allowlist: [
        "(", ")", ",", ".", "…", "&", "+", "-", "=", "*", "/", "#", "%", "!", "?", ":", "[", "]", "{", "}", "<", ">",
        "·", "•", "‐", "–", "—", "−", "|", "×", "→", "SeAT plus", "Seat Plus", "ISK", "N/A",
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
