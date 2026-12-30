<template>
  <!-- "Both": clicking opens the contents in a modal (fetched on demand); the href is the
       shareable character.item deep link that renders the full ItemDetails page on direct visit.
       With a slot it wraps that content (e.g. the compact row); without one it renders a
       stretched-link overlay that fills the nearest positioned ancestor, so the whole row is
       clickable without nesting a block element inside the anchor. An inspected character has no
       such page, so there it is a button. -->
  <component
    :is="inspectionUrls ? 'button' : 'a'"
    :type="inspectionUrls ? 'button' : undefined"
    :href="inspectionUrls ? undefined : itemUrl"
    :class="$slots.default ? undefined : 'absolute inset-0 z-10 focus:outline-hidden'"
    @click.stop.prevent="open"
  >
    <slot>
      <span class="sr-only">Open contents</span>
    </slot>
  </component>
  <teleport to="#destination">
    <WithDismissButtonModal
      v-model="openModal"
      width="4xl"
    >
      <DialogTitle
        as="h3"
        class="text-lg leading-6 font-medium text-gray-900"
      >
        Contents
      </DialogTitle>

      <ItemList
        v-if="contents.length"
        :items="contents"
        :compact="false"
        class="mt-4"
      />
      <p
        v-else
        class="mt-4 text-sm text-gray-500"
      >
        Loading…
      </p>
    </WithDismissButtonModal>
  </teleport>
</template>

<script setup>
import { inject, ref } from "vue";
import { DialogTitle } from "@headlessui/vue";
import WithDismissButtonModal from "@/Shared/Modals/WithDismissButtonModal.vue";
import ItemList from "./ItemList.vue";
import { useHttp } from "@inertiajs/vue3";
import { item as itemAction } from "@/actions/Seatplus/Web/Http/Controllers/Character/AssetsController";

// Renders <a> + <teleport> (two roots), so it can't auto-inherit fallthrough attrs.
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
