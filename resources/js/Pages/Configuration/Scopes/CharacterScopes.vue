<template>
  <div>
    <SectionHeading :level="3">
      Character Scopes
    </SectionHeading>
    <div class="mt-2 space-y-2">
      <ScopeToggle
        v-for="flavour in flavours"
        :key="flavour.text"
        :selected="selectedScopes"
        :scope="flavour"
        @update:selected="(selected) => emit('update:selectedScopes', selected)"
      />
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import ScopeToggle from "./ScopeToggle.vue";

const props = defineProps({
    scopes: {
        type: Object,
        required: true
    },
    selectedScopes: {
        type: Array,
        required: false,
        default: () => []
    }
});

const emit = defineEmits(['update:selectedScopes']);

const flavours = computed(() => _.map(props.scopes, (value, prop) => ({
    text: _.capitalize(prop),
    value: value
})))
</script>
