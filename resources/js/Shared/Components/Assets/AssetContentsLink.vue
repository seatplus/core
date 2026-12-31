<template>
  <!-- The href is the shareable deep link; an inspected character has no such page, so there it is a button. -->
  <!-- hand-built: covers the whole row, whose columns stay outside of it -->
  <component
    :is="inspectionUrls ? 'button' : 'a'"
    :type="inspectionUrls ? 'button' : undefined"
    :href="inspectionUrls ? undefined : itemUrl"
    data-test="asset-contents"
    class="absolute inset-0 z-10 cursor-pointer focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
    @click.stop.prevent="open"
  >
    <span class="sr-only">{{ trans('Open contents of :name', { name }) }}</span>
  </component>
  <WithDismissButtonModal
    v-model="openModal"
    width="4xl"
  >
    <DialogTitle
      :as="SectionHeading"
      :level="3"
    >
      {{ trans('Contents') }}
    </DialogTitle>

    <ItemList
      v-if="contents.length"
      :items="contents"
      :compact="false"
      class="mt-4"
    />
    <p
      v-else
      class="mt-4 text-sm text-content-muted"
    >
      {{ trans('Loading…') }}
    </p>
  </WithDismissButtonModal>
</template>

<script setup>
import { inject, ref } from "vue";
import { DialogTitle } from "@headlessui/vue";
import WithDismissButtonModal from "@/Shared/Modals/WithDismissButtonModal.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import ItemList from "./ItemList.vue";
import { useHttp } from "@inertiajs/vue3";
import { item as itemAction } from "@/actions/Seatplus/Web/Http/Controllers/Character/AssetsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

// Renders the link and its dialog (two roots), so it can't auto-inherit fallthrough attrs.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    characterId: {
        type: Number,
        required: true,
    },
    itemId: {
        type: Number,
        required: true,
    },
    name: {
        type: String,
        required: true,
    },
});

const http = useHttp({})
const openModal = ref(false)
const contents = ref([])

const inspectionUrls = inject("inspectionUrls", null)
const itemUrl = inspectionUrls?.item(props.itemId)
    ?? itemAction.url({ character_id: props.characterId, item_id: props.itemId })

const open = async () => {
    if (! contents.value.length) {
        // X-Modal returns [the container]; its `content` is the one level of contents.
        const data = await http.get(itemUrl, { headers: { 'X-Modal': true } })
        contents.value = data[0]?.content ?? []
    }

    openModal.value = true
}
</script>
