<template>
  <span class="inline-flex relative">
    <HeaderButton
      :secondary="true"
      @click="openSlideOver"
    >
      Select {{ type.replace(/^\w/, c => c.toUpperCase()) }}
    </HeaderButton>
    <span
      v-if="has_selected"
      class="absolute bottom-0 right-0 block h-2.5 w-2.5 rounded-full ring-2 ring-surface-raised bg-accent-solid"
      data-test="has-selection"
    >
      <span class="sr-only">A selection is active</span>
    </span>
  </span>
  <teleport to="#destination">
    <SlideOver v-model:open="open">
      <template #title>
        Select {{ type }}
      </template>
      <div class="relative overflow-y-auto">
        <div class="z-10 sticky top-0 bg-surface-overlay px-6 pt-1 pb-3">
          <TextField
            id="search"
            v-model="search"
            type="search"
            name="search"
            :icon="MagnifyingGlassIcon"
            :placeholder="`${type} name`"
            :label="`Search by ${type} name`"
            hide-label
          />
        </div>
        <EntitySelection
          :dispatch-transfer-object="dispatchTransferObject"
          :type="type"
          :search="search"
        />
      </div>
    </SlideOver>
  </teleport>
</template>

<script setup>
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import { computed, ref } from "vue";
import { usePage } from "@inertiajs/vue3";
import HeaderButton from "../../Layout/HeaderButton.vue";
import SlideOver from "../../Layout/SlideOver.vue";
import EntitySelection from "./EntitySelection.vue";
import { selectedIdsFromUrl } from "@/composables/useSelectedIds";
import { MagnifyingGlassIcon } from '@heroicons/vue/20/solid';

const props = defineProps({
    type: {
        type: String,
        default: () => 'character'
    }
});

const page = usePage();

const open = ref(false)
const search = ref('')

const has_selected = computed(() => selectedIdsFromUrl(window.location.search, props.type).length > 0)

const dispatchTransferObject = computed(() => page.props.dispatch_transfer_object != null ? page.props.dispatch_transfer_object : page.props.dispatchTransferObject)

function openSlideOver() {
    open.value = true
}
</script>
