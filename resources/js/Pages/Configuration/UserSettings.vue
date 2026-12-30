<template>
  <div class="space-y-3">
    <PageHeader :page-title="pageTitle" />

    <div class="bg-surface-raised shadow-sm overflow-hidden sm:rounded-lg">
      <div class="px-4 py-5 sm:px-6">
        <h3 class="text-lg leading-6 font-medium text-content">
          User Settings
        </h3>
        <p class="mt-1 max-w-2xl text-sm text-content-muted">
          Personal details and application.
        </p>
      </div>
      <div class="border-t border-line px-4 py-5 sm:p-0">
        <dl class="sm:divide-y sm:divide-line">
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Main Character
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <SelectComponent
                v-model:selected="selected"
                :options="options"
              />
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Characters
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <ul class="border border-line rounded-md divide-y divide-line">
                <li
                  v-for="character in user.data.characters"
                  :key="character.character_id"
                  class="pl-3 pr-4 py-3 flex items-center justify-between text-sm"
                >
                  <EntityBlock :entity="character" />
                </li>
              </ul>
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Language
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <select
                v-model="localeForm.locale"
                class="block w-full max-w-xs rounded-md border-line-strong shadow-xs focus:border-focus focus:ring-focus sm:text-sm disabled:opacity-50"
                :disabled="localeForm.processing"
                @change="updateLocale"
              >
                <option
                  v-for="code in locales"
                  :key="code"
                  :value="code"
                >
                  {{ localeName(code) }}
                </option>
              </select>
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Appearance
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <ThemeSwitcher class="max-w-xs" />
              <p class="mt-2 text-content-muted">
                Applies to this browser only.
              </p>
            </dd>
          </div>
          <!--          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Application for
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              Backend Developer
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Email address
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              margotfoster@example.com
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Salary expectation
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              $120,000
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              About
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              Fugiat ipsum ipsum deserunt culpa aute sint do nostrud anim incididunt cillum culpa consequat. Excepteur qui ipsum aliquip consequat sint. Sit id mollit nulla mollit nostrud in ea officia proident. Irure nostrud pariatur mollit ad adipisicing reprehenderit deserunt qui eu.
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              Attachments
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <ul class="border border-line rounded-md divide-y divide-line">
                <li class="pl-3 pr-4 py-3 flex items-center justify-between text-sm">
                  <div class="w-0 flex-1 flex items-center">
                    &lt;!&ndash;                    <PaperClipIcon class="shrink-0 h-5 w-5 text-content-subtle" aria-hidden="true" />&ndash;&gt;
                    <span class="ml-2 flex-1 w-0 truncate">
                      resume_back_end_developer.pdf
                    </span>
                  </div>
                  <div class="ml-4 shrink-0">
                    <a
                      href="#"
                      class="font-medium text-accent hover:text-accent-hover"
                    >
                      Download
                    </a>
                  </div>
                </li>
                <li class="pl-3 pr-4 py-3 flex items-center justify-between text-sm">
                  <div class="w-0 flex-1 flex items-center">
                    &lt;!&ndash;                    <PaperClipIcon class="shrink-0 h-5 w-5 text-content-subtle" aria-hidden="true" />&ndash;&gt;
                    <span class="ml-2 flex-1 w-0 truncate">
                      coverletter_back_end_developer.pdf
                    </span>
                  </div>
                  <div class="ml-4 shrink-0">
                    <a
                      href="#"
                      class="font-medium text-accent hover:text-accent-hover"
                    >
                      Download
                    </a>
                  </div>
                </li>
              </ul>
            </dd>
          </div>-->
        </dl>
      </div>
    </div>

    <Link
      :href="logoutUrl"
      method="post"
      as="button"
      class="inline-flex mx-auto w-full items-center px-6 py-3 border border-transparent text-base font-medium rounded-md shadow-xs text-white bg-accent-solid hover:bg-accent-solid-hover focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-offset-surface-raised focus:ring-focus"
    >
      Logout
    </Link>
  </div>
</template>

<script setup>
import {computed, ref, watch} from "vue";
import { useForm, usePage, Link } from "@inertiajs/vue3";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import SelectComponent from "@/Shared/Components/SelectComponent.vue";
import ThemeSwitcher from "@/Shared/Components/ThemeSwitcher.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { localeName } from "@/i18n/localeName";
import LogoutController from "@/actions/Seatplus/Web/Http/Controllers/Auth/LogoutController";
import { update as postLocale } from "@/actions/Seatplus/Web/Http/Controllers/LocaleController";
import SwitchMainCharacterController from "@/actions/Seatplus/Auth/Http/Controllers/SwitchMainCharacterController";

const props = defineProps({
    user: {
        type: Object,
        required: true
    }
});

const selected = ref({
    character_id: _.get(props.user, 'data.mainCharacter.character_id'),
    name: _.get(props.user, 'data.mainCharacter.name'),
})

const form = useForm({
    character_id: _.get(props.user, 'data.mainCharacter.character_id')
})

const options = computed(() => {
    let characters = _.get(props.user, 'data.characters', [])

    return _.map(characters, character => {
        return {
            character_id: character.character_id,
            name: character.name
        }
    })
})

watch(selected, () =>  {
    // The route is PUT main-character/switch/{new_character_id}; the id goes in the
    // path (the controller ignores the body), so build the URL with the selected id.
    form.put(SwitchMainCharacterController.url({ new_character_id: selected.value.character_id }))
})

const page = usePage()

const locales = computed(() => _.get(page.props, 'locales', {}))

const localeForm = useForm({
    locale: _.get(page.props, 'locale'),
})

const pageTitle = 'User Settings'
const logoutUrl = LogoutController.url()

// `translations` is a reactive Inertia prop now — the redirect back re-renders
// in the newly-selected language without a full page reload.
const updateLocale = () => {
    localeForm.post(postLocale.url(), {
        preserveScroll: true,
    })
}
</script>

<style scoped>

</style>
