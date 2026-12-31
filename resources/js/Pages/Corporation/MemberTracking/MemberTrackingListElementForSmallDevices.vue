<template>
  <li
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="sm:hidden space-y-3 p-4 text-sm text-content-secondary"
  >
    <EntityBlock
      v-if="member.character"
      :entity="member.character"
      :image-size="10"
      name-font-size="base"
    />
    <EntityByIdBlock
      v-else
      :id="member.character_id"
      :with-sub-text="false"
      :image-size="10"
      name-font-size="base"
    />
    <div class="space-y-2">
      <div class="flex items-center gap-1.5">
        <MapPinIcon
          class="shrink-0 h-5 w-5 text-content-subtle"
          aria-hidden="true"
        />
        <span class="min-w-0 wrap-break-word">{{ locationName }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <EveImage
          :object="{type_id: member.ship_type_id, name: ''}"
          :size="256"
          class="shrink-0"
          tailwind_class="h-5 w-5 rounded-full"
        />
        <span class="min-w-0 wrap-break-word">{{ member.ship?.name ?? trans('Unknown Ship') }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <CakeIcon
          class="shrink-0 h-5 w-5 text-content-subtle"
          aria-hidden="true"
        />
        <span class="text-content-muted">{{ trans('Joined') }}</span>
        <Time
          format="YYYY-MM-DD HH:mm:ss"
          :timestamp="member.start_date"
        />
      </div>
      <div class="flex items-center gap-1.5">
        <CalendarIcon
          class="shrink-0 h-5 w-5 text-content-subtle"
          aria-hidden="true"
        />
        <span class="text-content-muted">{{ trans('Last Login') }}</span>
        <Time
          format="YYYY-MM-DD HH:mm:ss"
          :timestamp="member.logon_date"
        />
      </div>
    </div>
  </li>
</template>

<script setup>
import { computed } from "vue";
import { CakeIcon, CalendarIcon, MapPinIcon } from "@heroicons/vue/20/solid";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import EveImage from "@/Shared/EveImage.vue";
import Time from "@/Shared/Time.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    member: {
        required: true,
        type: Object
    },
    even: {
        required: true,
        type: Number
    }
});

const locationName = computed(() => props.member.location?.name ?? trans('Unknown Location'))
</script>
