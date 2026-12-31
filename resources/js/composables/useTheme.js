import { createGlobalState, useColorMode, useStorage } from '@vueuse/core';

// Light stays the default until every page uses the semantic colours.
export const useTheme = createGlobalState(() => {
    const { store } = useColorMode({
        // A stored default would look like a choice and hide a later change of the default.
        storageRef: useStorage('seatplus-theme', 'light', undefined, { writeDefaults: false }),
        modes: { light: '' },
    });

    return { theme: store };
});
