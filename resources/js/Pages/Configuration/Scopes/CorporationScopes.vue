<template>
  <div>
    <SectionHeading :level="3">
      {{ trans('Corporation Scopes') }}
    </SectionHeading>
    <div class="mt-2 space-y-2">
      <ScopeToggle
        v-for="flavour in flavours"
        :key="flavour.key"
        :selected="selectedScopes"
        :scope="flavour"
        @update:selected="select"
      />
    </div>
  </div>
</template>

<script setup>
import { computed, watch } from "vue";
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
        type    : Array,
        required: false,
        default: () => []
    }
});

const emit = defineEmits(['update:selectedScopes']);

const { trans } = useTranslations()
const scopeLabel = useScopeLabel()

const ROLE_SCOPE = 'esi-characters.read_corporation_roles.v1'
const DIVISION_SCOPE = 'esi-corporations.read_divisions.v1'
const SCOPES_WITH_DIVISIONS = ['esi-wallet.read_corporation_wallets.v1', 'esi-assets.read_corporation_assets.v1']

const flavours = computed(() => _.map(props.scopes, (value, prop) => ({
    key: prop,
    text: scopeLabel(prop),
    value: value
})))

const corporationScopes = computed(() => _.flatten(_.values(props.scopes)))

function select(selected) {
    const required = []

    if (_.intersection(SCOPES_WITH_DIVISIONS, selected).length > 0)
        required.push(DIVISION_SCOPE)

    if (_.intersection(corporationScopes.value, selected).length > 0)
        required.push(ROLE_SCOPE)

    emit('update:selectedScopes', _.union(selected, required))
}

// Corporation scopes are useless without the role scope, which the character scopes can switch off.
watch(() => props.selectedScopes, (selected) => {
    if (selected.includes(ROLE_SCOPE) || _.intersection(corporationScopes.value, selected).length === 0)
        return

    emit('update:selectedScopes', _.difference(selected, corporationScopes.value))
}, { immediate: true })
</script>
