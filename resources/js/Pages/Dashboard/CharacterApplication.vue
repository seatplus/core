<template>
  <div class="mb-4">
    {{ trans('This corporation accepts recruits on a character level. This means every character must apply individually and a possible set of required scopes is only applied to the enlisted characters of yours.') }}
  </div>
  <ul class="border border-line rounded-md divide-y divide-line text-left">
    <ListRow
      v-for="character in ownedCharacters"
      :key="character.character_id"
    >
      <template #leading>
        <EveImage
          :object="character"
          :size="256"
          tailwind_class="h-5 w-5 rounded-full"
        />
      </template>
      <p class="truncate font-medium text-content">
        {{ character.name }}
      </p>
      <template #trailing>
        <Button
          v-if="hasApplied(character.character_id)"
          button-size="xs"
          class="shrink-0"
          @click="remove(character.character_id)"
        >
          <UserMinusIcon
            class="-ml-0.5 mr-1 h-4 w-4 text-danger-icon"
            aria-hidden="true"
          />
          {{ trans('Remove Application') }}
        </Button>
        <Button
          v-else
          button-size="xs"
          class="shrink-0"
          @click="apply(character.character_id)"
        >
          <UserPlusIcon
            class="-ml-0.5 mr-1 h-4 w-4 text-accent"
            aria-hidden="true"
          />
          {{ trans('Apply') }}
        </Button>
      </template>
    </ListRow>
  </ul>
</template>

<script setup>
import {computed} from "vue";
import { router, usePage } from '@inertiajs/vue3'
import EveImage from "@/Shared/EveImage.vue"
import Button from "@/Shared/Layout/Button.vue"
import ListRow from "@/Shared/Layout/ListRow.vue"
import {UserPlusIcon, UserMinusIcon} from "@heroicons/vue/20/solid";
import { apply as postApplication, pullCharacterApplication } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    enlistment: {
        type: Object,
        required: true
    },
    applicationResults: {
        type: Array,
        required: true
    }
});

// Always the server's list, because a withdrawal can be refused.
const applications = computed(() => props.applicationResults)

const ownedCharacters = computed(() => usePage().props.user.data.characters)
const applicants = computed(() => {

    if(!hasApplications.value || props.enlistment.type !== 'character')
        return []

    return _.map(applications.value, (application) => _.get(application, 'applicationable'))

})
const hasApplications = computed(() =>  !!applications.value)

const hasApplied = (character_id) =>  _.findIndex(applicants.value, {character_id: character_id}) > -1

const apply = (character_id) => router.post(postApplication.url(), {
    corporation_id: props.enlistment.corporation_id,
    character_id: character_id
}, {
    preserveState: true
})

const remove = (character_id) => router.delete(pullCharacterApplication.url(character_id), {
    preserveState: true
})
</script>
