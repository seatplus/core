<template>
  <div>
    <AppHead :app-title="name" />
    <PageHeader :breadcrumbs="breadcrumbs">
      <span class="flex items-center gap-4">
        <EveImage
          :object="object"
          :size="256"
          tailwind_class="h-12 w-12 rounded-full"
        />
        {{ name }}
      </span>
    </PageHeader>

    <ItemLayout :items="object.content" />
  </div>
</template>

<script setup>
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue"
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import ItemLayout from "@/Shared/Components/ItemLayout.vue";
import AppHead from "@/Shared/AppHead.vue";
import { index as assetsRoute, item as itemRoute } from "@/actions/Seatplus/Web/Http/Controllers/Character/AssetsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    item: {
        type    : Object,
        required: true
    },
});

const object = _.first(props.item.data)
const name = object.name ?? object.type?.name ?? ''
const breadcrumbs = computed(() => [
    {
        name: trans('Character Assets'),
        route: assetsRoute.url()
    },
    ...(object.container ? [{
        name: object.container.name,
        route: itemRoute.url({character_id: object.owner_id, item_id: object.container.item_id})
    }] : []),
])
</script>
