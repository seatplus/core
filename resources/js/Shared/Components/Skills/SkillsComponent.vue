<template>
  <div class="space-y-4">
    <div class="flex flex-col gap-4 border-b border-line pb-4 sm:flex-row sm:items-end">
      <EntityByIdBlock
        :id="characterId"
        class="min-w-0 grow"
      />
      <div
        v-if="skills.length > 0"
        class="flex shrink-0 gap-4 text-xs text-content-muted"
      >
        <span class="flex items-center gap-1">
          <StarIcon
            class="h-4 w-4"
            aria-hidden="true"
          />
          {{ trans('Active level') }}
        </span>
        <span class="flex items-center gap-1">
          <StarIconOutline
            class="h-4 w-4"
            aria-hidden="true"
          />
          {{ trans('Trained, not active') }}
        </span>
      </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div>
        <SkillQueue :skill-queue="skillQueue" />
      </div>
      <div class="sm:col-span-2 space-y-4">
        <Skills :skills="skills" />
      </div>
    </div>
  </div>
</template>

<script setup>
import { StarIcon } from "@heroicons/vue/20/solid";
import { StarIcon as StarIconOutline } from "@heroicons/vue/24/outline";
import Skills from "./Skills.vue";
import SkillQueue from "./SkillQueue.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

defineProps({
    characterId: {
        type: Number,
        required: true
    },
    skills: {
        type: Array,
        default: () => []
    },
    skillQueue: {
        type: Array,
        default: () => []
    }
});
</script>
