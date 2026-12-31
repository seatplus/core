<template>
  <div>
    <SectionHeading :level="3">
      {{ trans('Character Scopes') }}
    </SectionHeading>
    <div class="mt-2 space-y-2">
      <ScopeToggle
        v-for="flavour in flavours"
        :key="flavour.key"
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
import { useScopeLabel } from "@/composables/useScopeLabel";
import { useTranslations } from "@/composables/useTranslations";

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

const { trans } = useTranslations()
const scopeLabel = useScopeLabel()

const flavours = computed(() => _.map(props.scopes, (value, prop) => ({
    key: prop,
    text: scopeLabel(prop),
    value: value
})))
</script>
