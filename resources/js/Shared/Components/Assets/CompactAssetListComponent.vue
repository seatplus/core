<template>
  <div class="hidden lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)_7rem_7rem_1.25rem] gap-x-4 border-b border-line bg-surface-muted px-6 py-1 text-sm font-medium text-content-muted lg:grid">
    <div>{{ trans('Type') }}</div>
    <div>{{ trans('Group') }}</div>
    <div class="text-right">
      {{ trans('Quantity') }}
    </div>
    <div class="text-right">
      {{ trans('Volume') }}
    </div>
  </div>
  <ul>
    <CompactAssetListElement
      v-for="(item, index) in items"
      :key="item.item_id"
      :entry="item"
      :even="index%2"
    />
  </ul>
</template>

<script setup>
import CompactAssetListElement from "./CompactAssetListElement.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

defineProps({
    items: {
        required: true,
        type: Array
    }
});
</script>
