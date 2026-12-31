<template>
  <div
    v-if="affectedCharacters.length"
    data-test="scope-warning"
    class="bg-warning-surface text-warning-content text-sm text-left shadow-sm dark:ring-1 dark:ring-line sm:rounded-lg"
  >
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:px-6">
      <div class="flex min-w-0 flex-1 basis-60 items-start gap-3">
        <ExclamationTriangleIcon
          class="size-5 shrink-0 text-warning-icon"
          aria-hidden="true"
        />
        <p class="min-w-0 font-medium">
          {{ summary }}
        </p>
      </div>
      <div class="ml-auto flex shrink-0 items-center gap-3">
        <!-- hand-built: keeps the warning colour; no Disclosure, because all pages share the state -->
        <button
          type="button"
          class="cursor-pointer rounded-md px-2 py-1 font-medium underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
          :aria-expanded="openScopeWarning"
          :aria-controls="openScopeWarning ? detailsId : undefined"
          @click="flipScopeWarning"
        >
          {{ trans(openScopeWarning ? 'Hide details' : 'Show details') }}
        </button>
        <Button
          v-if="affectedCharacters.length === 1 && !$page.props.user.data.impersonating"
          external
          :href="stepUpUrl(affectedCharacters[0])"
          :aria-label="trans('Fix permissions of :name', { name: affectedCharacters[0].name })"
          button-size="small"
          class="shrink-0"
        >
          {{ trans('Fix') }}
        </Button>
      </div>
    </div>

    <ul
      v-if="openScopeWarning"
      :id="detailsId"
      class="divide-y divide-warning-line/40 border-t border-warning-line/40 px-4 sm:px-6"
    >
      <li
        v-for="character in affectedCharacters"
        :key="character.character_id"
        class="flex items-start gap-3 py-3"
      >
        <EveImage
          :object="character"
          :size="64"
          class="shrink-0"
          tailwind_class="size-8 rounded-full"
        />
        <div class="min-w-0 flex-1">
          <p class="font-medium wrap-break-word">
            {{ character.name }}
          </p>
          <ul class="mt-1 text-xs text-warning-content-muted">
            <li
              v-for="scope in character.missing_scopes"
              :key="scope"
              class="break-all"
            >
              {{ scope }}
            </li>
          </ul>
        </div>
        <Button
          v-if="affectedCharacters.length > 1 && !$page.props.user.data.impersonating"
          external
          :href="stepUpUrl(character)"
          :aria-label="trans('Fix permissions of :name', { name: character.name })"
          button-size="small"
          class="shrink-0"
        >
          {{ trans('Fix') }}
        </Button>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed, useId } from "vue";
import { usePage } from "@inertiajs/vue3";
import { ExclamationTriangleIcon } from "@heroicons/vue/20/solid";
import EveImage from "@/Shared/EveImage.vue";
import Button from "@/Shared/Layout/Button.vue";
import StepUpController from "@/actions/Seatplus/Auth/Http/Controllers/Auth/StepUpController";
import { useGlobalState } from "@/Functions/useGlobalState";
import { useTranslations } from "@/composables/useTranslations";

const { trans, trans_choice } = useTranslations();

const props = defineProps({
    dispatchTransferObject: {
        type: Object,
        required: true
    }
})

const page = usePage()
const detailsId = useId()
const { openScopeWarning, flipScopeWarning } = useGlobalState()

const affectedCharacters = computed(() => {
    const requiredScopes = props.dispatchTransferObject.required_scopes ?? []

    return _.map(page.props.user.data.characters, (character) => ({
        character_id: character.character_id,
        name: character.name,
        missing_scopes: _.difference(requiredScopes, character.scopes),
    })).filter((character) => character.missing_scopes.length > 0)
})

const summary = computed(() => trans_choice(
    ':count character is missing permissions|:count characters are missing permissions',
    affectedCharacters.value.length,
))

// The callback validates `redirect` and returns the user to it.
const stepUpUrl = (character) => StepUpController.url(character.character_id, {
    query: {
        add_scopes: character.missing_scopes.join(','),
        redirect: page.url,
    },
})
</script>
