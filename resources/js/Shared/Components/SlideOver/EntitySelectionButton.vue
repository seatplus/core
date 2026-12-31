<template>
  <span class="inline-flex relative">
    <HeaderButton
      :secondary="true"
      @click="openSlideOver"
    >
      {{ texts.button }}
    </HeaderButton>
    <span
      v-if="has_selected"
      class="absolute bottom-0 right-0 block h-2.5 w-2.5 rounded-full ring-2 ring-surface-raised bg-accent-solid"
      data-test="has-selection"
    >
      <span class="sr-only">{{ trans('A selection is active') }}</span>
    </span>
  </span>
  <SlideOver v-model:open="open">
    <template #title>
      {{ texts.title }}
    </template>
    <div class="relative overflow-y-auto">
      <div class="z-10 sticky top-0 bg-surface-overlay px-6 pt-1 pb-3">
        <TextField
          v-model="search"
          type="search"
          name="search"
          :icon="MagnifyingGlassIcon"
          :placeholder="texts.placeholder"
          :label="texts.search"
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
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    type: {
        type: String,
        default: () => 'character'
    }
});

const page = usePage();

const open = ref(false)
const search = ref('')

const texts = computed(() => props.type === 'corporation'
    ? {
        button: trans('Select Corporation'),
        title: trans('Select corporation'),
        placeholder: trans('corporation name'),
        search: trans('Search by corporation name'),
    }
    : {
        button: trans('Select Character'),
        title: trans('Select character'),
        placeholder: trans('character name'),
        search: trans('Search by character name'),
    })

const has_selected = computed(() => selectedIdsFromUrl(window.location.search, props.type).length > 0)

const dispatchTransferObject = computed(() => page.props.dispatch_transfer_object != null ? page.props.dispatch_transfer_object : page.props.dispatchTransferObject)

function openSlideOver() {
    open.value = true
}
</script>
