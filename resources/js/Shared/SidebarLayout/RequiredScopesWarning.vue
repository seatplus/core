<template>
  <div v-if="missing_characters_scopes.length >0 ">
    <Disclosure
      v-slot="{ open }"
      :default-open="state"
      class="bg-warning-surface shadow-sm sm:rounded-lg"
    >
      <div class="px-4 py-5 sm:p-6">
        <DisclosureButton
          class="flex w-full justify-between"
          @click="flipState"
        >
          <span>
            <h3 class="text-lg leading-6 font-medium text-warning-content text-left">
              Missing scopes warning
            </h3>
            <p class="text-base leading-6 font-medium text-warning-content">
              Some characters are missing some scopes on their refresh_token for seatplus to fetch information from esi.
            </p>
          </span>

          <ChevronRightIcon
            :class="open && 'rotate-90 transform'"
            class="h-5 w-5 text-warning-content"
          />
        </DisclosureButton>

        <DisclosurePanel class="mt-8 bg-surface-raised shadow-sm overflow-hidden rounded-md">
          <ul class="divide-y divide-warning-line">
            <li
              v-for="character in missing_characters_scopes"
              :key="character.name"
              class=" px-6 py-4 sm:flex sm:items-start sm:justify-between bg-warning-surface-strong"
            >
              <div class="sm:flex sm:items-start">
                <eve-image
                  :object="character"
                  :size="128"
                />
                <div class="mt-3 sm:mt-0 sm:ml-4">
                  <div class="text-sm leading-5 font-medium text-warning-content">
                    {{ character.name }}
                  </div>
                  <div class="mt-1 text-sm leading-5 text-warning-content-muted sm:flex sm:items-center">
                    {{ getMissingText(character.missing_scopes) }}
                  </div>
                </div>
              </div>
              <div class="mt-4 sm:mt-0 sm:ml-6 sm:shrink-0">
                <span class="inline-flex rounded-md shadow-xs">
                  <a
                    :href="stepUpUrl(character)"
                    class="inline-flex items-center px-4 py-2 border border-line-strong text-sm leading-5 font-medium rounded-md text-content-secondary bg-surface-raised hover:text-content-muted focus:outline-hidden focus:border-blue-300 focus:ring-blue active:text-content-secondary active:bg-surface-muted transition ease-in-out duration-150"
                  >
                    Fix
                  </a>
                </span>
              </div>
            </li>

            <!-- More items... -->
          </ul>
        </DisclosurePanel>
        <ul class="mt-5 rounded-md bg-warning-surface-strong divide-y divide-warning-line" />
      </div>
    </Disclosure>
  </div>
</template>

<script setup>
import EveImage from "@/Shared/EveImage.vue"
import {usePage} from "@inertiajs/vue3";
import {computed} from "vue";
import StepUpController from "@/actions/Seatplus/Auth/Http/Controllers/Auth/StepUpController";

import {
    Disclosure,
    DisclosureButton,
    DisclosurePanel,
} from '@headlessui/vue'
import { ChevronRightIcon } from '@heroicons/vue/20/solid'
import {useGlobalState} from "@/Functions/useGlobalState";


const props = defineProps({
  dispatchTransferObject: {
    type: Object,
    required: true
  }
})

const requiredScopes = _.get(props.dispatchTransferObject, 'required_scopes', [])
const characters = usePage().props.user.data.characters

// Explicit origin for the step-up return url (the callback stores this, validated, as `rurl`).
const currentUrl = computed(() => usePage().url)

const globalState = useGlobalState()
const state = globalState.openScopeWarning

const flipState = function () {
    globalState.flipScopeWarning()
}

const missing_characters_scopes = computed( function () {
    let returnValue = []

    _.forEach(characters, function (character) {

        let missing_scopes = _.difference(requiredScopes, character.scopes)

        if(_.isEmpty(missing_scopes))
            return

        returnValue.push({
            character_id: character.character_id,
            name: character.name,
            missing_scopes: missing_scopes
        })
    })

    return returnValue;
})
const getMissingText = function(missing_scopes) {

    return 'Missing the following scopes: ' + _.join(missing_scopes, ', ')
}

const getMissingScopeString = function (missing_scopes) {
    return _.toString(missing_scopes)
}

const stepUpUrl = (character) => StepUpController.url(character.character_id, {
    query: {
        add_scopes: getMissingScopeString(character.missing_scopes),
        redirect: currentUrl.value,
    },
})

</script>
