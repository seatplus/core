<template>
  <!-- hand-built: a whole card that opens a dialog -->
  <button
    type="button"
    aria-haspopup="dialog"
    class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-lg border border-line-strong bg-surface-raised px-6 py-5 text-left shadow-xs transition-colors duration-150 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    @click="openModal = true"
  >
    <EntityBlock
      :entity="enlistment.corporation"
      class="min-w-0"
    />
    <Badge
      v-if="hasApplications"
      variant="accent"
      data-test="open-application"
    >
      {{ trans('Applied') }}
    </Badge>
  </button>
  <ModalWithFooter v-model="openModal">
    <template #symbol>
      <div class="shrink-0 flex items-center justify-center">
        <EveImage
          :object="enlistment"
          :size="256"
          tailwind_class="h-12 w-12 rounded-full"
        />
      </div>
    </template>
    <template #title>
      {{ enlistment.corporation.name }}
    </template>
    <template #description>
      <CharacterApplication
        v-if="enlistment.type === 'character'"
        :enlistment="enlistment"
        :application-results="enlistment.applications"
      />
      <span v-else>
        {{ trans('This corporation accepts recruits on a user level. This means once you enlist, every character within your user account must comply with a possible set of scopes at all time.') }}
      </span>
    </template>
    <template
      v-if="enlistment.type !== 'character'"
      #buttons
    >
      <Button
        v-if="hasApplications"
        variant="danger"
        :href="deleteUserApplicationUrl"
        method="delete"
        :preserve-state="false"
        class="w-full sm:w-auto"
      >
        <UserMinusIcon
          class="-ml-1 mr-2 h-5 w-5"
          aria-hidden="true"
        />
        {{ trans('Remove Application') }}
      </Button>
      <Button
        v-else
        variant="primary"
        :href="postApplicationUrl"
        method="post"
        :data="{corporation_id: enlistment.corporation_id}"
        :preserve-state="false"
        class="w-full sm:w-auto"
      >
        <UserPlusIcon
          class="-ml-1 mr-2 h-5 w-5"
          aria-hidden="true"
        />
        {{ trans('Apply') }}
      </Button>
    </template>
  </ModalWithFooter>
</template>

<script setup>
import {computed, ref} from "vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import ModalWithFooter from "@/Shared/Modals/ModalWithFooter.vue";
import EveImage from "@/Shared/EveImage.vue";
import CharacterApplication from "./CharacterApplication.vue";
import {UserPlusIcon, UserMinusIcon} from "@heroicons/vue/20/solid";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import { apply, pullUserApplication } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    enlistment: {
        type: Object,
        required: true
    }
});

const openModal = ref(false)

// OnboardingController attaches only the user's own open applications.
const hasApplications = computed(() => !_.isEmpty(props.enlistment.applications))

const postApplicationUrl = apply.url()
const deleteUserApplicationUrl = pullUserApplication.url()
</script>
