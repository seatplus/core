<template>
  <BarWithUnderline
    :tabs="tabs"
    @select="changeActiveTab"
  />
  <AssetsComponent
    :key="activeTab.scrollKey"
    :scroll-key="activeTab.scrollKey"
    :filter="activeTab.filter"
    :location-url="locationUrl"
    context="recruitment"
    :compact="true"
  />
</template>

<script setup>
import BarWithUnderline from "@/Shared/Layout/Tabs/BarWithUnderline.vue";
import {computed, ref} from "vue";
import AssetsComponent from "@/Shared/Components/Assets/AssetsComponent.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    watchlist: {
        required: true,
        type: Object
    },
    locationUrl: {
        required: true,
        type: Function
    }
})

const tabs = computed(() => {
    // check if the watchlist prop is not empty
    const has_watchlist = Object.values(props.watchlist).some(array => array.length > 0);

    return [
        ...(has_watchlist ? [{id: 1, name: trans('Watchlisted Assets'), scrollKey: 'watchlist_assets', filter: props.watchlist}] : []),
        {id: 2, name: trans('All Assets'), scrollKey: 'assets'},
        {id: 3, name: trans('Assets in Unknown Locations'), scrollKey: 'unknown_assets'},
    ]
})

const activeTab = ref(tabs.value[0])

const changeActiveTab = (tab) => activeTab.value = tab

</script>
