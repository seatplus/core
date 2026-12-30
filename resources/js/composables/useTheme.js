import { createGlobalState, useColorMode } from '@vueuse/core';

// Light stays the default until every page uses the semantic colours.
export const useTheme = createGlobalState(() => {
    const { store } = useColorMode({
        storageKey: 'seatplus-theme',
        initialValue: 'light',
        modes: { light: '' },
    });

    return { theme: store };
});
