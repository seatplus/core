<template>
  <div class="mb-4">
    This corporation accepts recruits on a character level. This means every character must apply individually and a possible set of required scopes is only applied to the enlisted characters of yours.
  </div>
  <ul class="border border-line rounded-md divide-y divide-line text-left">
    <li
      v-for="character in ownedCharacters"
      :key="character.character_id"
      class="pl-3 pr-4 py-3 flex items-center justify-between text-sm"
    >
      <div class="min-w-0 flex-1 flex items-center">
        <EveImage
          :object="character"
          :size="256"
          tailwind_class="h-5 w-5 rounded-full"
        />
        <span class="ml-2 flex-1 truncate font-medium text-content">
          {{ character.name }}
        </span>
      </div>
      <div class="ml-4 shrink-0">
        <Button
          v-if="hasApplied(character.character_id)"
          :is-inertia-button="false"
          button-size="xs"
          @click="remove(character.character_id)"
        >
          <UserMinusIcon
            class="-ml-0.5 mr-1 h-4 w-4 text-danger-icon"
            aria-hidden="true"
          />
          Remove Application
        </Button>
        <Button
          v-else
          :is-inertia-button="false"
          button-size="xs"
          @click="apply(character.character_id)"
        >
          <UserPlusIcon
            class="-ml-0.5 mr-1 h-4 w-4 text-accent"
            aria-hidden="true"
          />
          Apply
        </Button>
      </div>
    </li>
  </ul>
</template>

<script setup>
import {computed} from "vue";
import { router, usePage } from '@inertiajs/vue3'
import EveImage from "@/Shared/EveImage.vue"
import Button from "@/Shared/Layout/Button.vue"
import {UserPlusIcon, UserMinusIcon} from "@heroicons/vue/20/solid";
import { apply as postApplication, pullCharacterApplication } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";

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
