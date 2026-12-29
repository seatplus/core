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
        ...(has_watchlist ? [{id: 1, name: 'Watchlisted Assets', scrollKey: 'watchlist_assets', filter: props.watchlist}] : []),
        {id: 2, name: 'All Assets', scrollKey: 'assets'},
        {id: 3, name: 'Assets in Unknown Locations', scrollKey: 'unknown_assets'},
    ]
})

const activeTab = ref(tabs.value[0])

const changeActiveTab = (tab) => activeTab.value = tab

</script>
