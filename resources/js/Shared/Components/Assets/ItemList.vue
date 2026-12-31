<template>
  <div>
    <CompactAssetListComponent
      v-if="compact"
      :items="items"
    />
    <ul
      v-else
      class="divide-y divide-line"
    >
      <WideAssetListComponent :items="items" />
    </ul>
  </div>
</template>

<script setup>

  import CompactAssetListComponent from "./CompactAssetListComponent.vue";
  import WideAssetListComponent from "./WideAssetListComponent.vue";

  defineProps({
    items: {
      required: true,
      type: Array
    },
    compact: {
      default: false,
      type: Boolean
    }
  })
</script>
