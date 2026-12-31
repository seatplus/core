<template>
  <EmptyState
    v-if="isEmpty"
    :icon="AcademicCapIcon"
    :level="3"
    :title="trans('No skills found.')"
    :description="trans('This character has no trained skills yet, or the data has not been fetched.')"
  />

  <template v-else>
    <CardWithHeader
      v-for="(groupSkills, group) in groupedSkills"
      :key="group"
    >
      <template #header>
        <SectionHeading :level="3">
          {{ group }}
          <template #actions>
            <span class="text-sm tabular-nums text-content-muted">{{ trans(':count total skillpoints', { count: sumSkillpoints(groupSkills) }) }}</span>
          </template>
        </SectionHeading>
      </template>
      <ul class="divide-y divide-line px-4 sm:px-6">
        <li
          v-for="skill in groupSkills"
          :key="skill.skill_id"
          class="flex items-center justify-between gap-4 py-3"
        >
          <span class="min-w-0 text-sm font-medium text-content">
            {{ skill.name }}
          </span>
          <span
            role="img"
            :aria-label="levelLabel(skill)"
            class="flex w-20 shrink-0 text-content-secondary"
          >
            <component
              :is="level <= skill.active_skill_level ? StarIcon : StarIconOutline"
              v-for="level in skill.trained_skill_level"
              :key="level"
              class="h-4 w-4"
            />
          </span>
        </li>
      </ul>
    </CardWithHeader>
  </template>
</template>

<script setup>
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { computed } from "vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { StarIcon } from "@heroicons/vue/20/solid";
import { StarIcon as StarIconOutline, AcademicCapIcon } from "@heroicons/vue/24/outline";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    skills: {
        type: Array,
        default: () => [],
    },
});

const groupedSkills = computed(() => _.chain(props.skills)
    .map((skill) => ({
        ...skill,
        name: _.get(skill, "type.name"),
        group: _.get(skill, "type.group.name"),
    }))
    .groupBy("group")
    .value());

const isEmpty = computed(() => props.skills.length === 0);

const sumSkillpoints = (skillGroup) => formatNumber(_.sumBy(skillGroup, "skillpoints_in_skill"));

const levelLabel = ({ trained_skill_level, active_skill_level }) => active_skill_level < trained_skill_level
    ? trans('Level :trained of 5, :active active', { trained: trained_skill_level, active: active_skill_level })
    : trans('Level :trained of 5', { trained: trained_skill_level });
</script>
