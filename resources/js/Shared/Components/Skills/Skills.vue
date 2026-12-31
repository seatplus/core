<template>
  <div
    v-if="isEmpty"
    class="text-center py-12"
  >
    <AcademicCapIcon
      class="mx-auto h-12 w-12 text-content-subtle"
      aria-hidden="true"
    />
    <h3 class="mt-2 text-sm font-semibold text-content">
      No skills found.
    </h3>
    <p class="mt-1 text-sm text-content-muted">
      This character has no trained skills yet, or the data has not been fetched.
    </p>
  </div>

  <template v-else>
    <CardWithHeader
      v-for="(groupSkills, group) in groupedSkills"
      :key="group"
    >
      <template #header>
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
          <h3 class="text-lg leading-6 font-medium text-content">
            {{ group }}
          </h3>
          <span class="text-sm tabular-nums text-content-muted">{{ sumSkillpoints(groupSkills) }} total skillpoints</span>
        </div>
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
import { computed } from "vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { StarIcon } from "@heroicons/vue/20/solid";
import { StarIcon as StarIconOutline, AcademicCapIcon } from "@heroicons/vue/24/outline";

const { formatNumber } = useLocaleFormat()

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
    ? `Level ${trained_skill_level} of 5, ${active_skill_level} active`
    : `Level ${trained_skill_level} of 5`;
</script>
