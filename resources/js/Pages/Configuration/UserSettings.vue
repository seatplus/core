<template>
  <div class="space-y-6">
    <PageHeader :page-title="trans('User Settings')" />

    <Card :padded="false">
      <div class="px-4 py-5 sm:p-0">
        <dl class="sm:divide-y sm:divide-line">
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              {{ trans('Main Character') }}
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <SelectComponent
                v-model:selected="selected"
                :button-label="trans('Main Character')"
                :options="options"
              />
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              {{ trans('Characters') }}
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <ul class="border border-line rounded-md divide-y divide-line">
                <ListRow
                  v-for="character in user.data.characters"
                  :key="character.character_id"
                >
                  <EntityBlock :entity="character" />
                </ListRow>
              </ul>
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              {{ trans('Language') }}
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <SelectField
                v-model="localeForm.locale"
                :label="trans('Language')"
                hide-label
                class="max-w-xs"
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
              </SelectField>
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              {{ trans('Appearance') }}
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <ThemeSwitcher class="max-w-xs" />
              <p class="mt-2 text-content-muted">
                {{ trans('Applies to this browser only.') }}
              </p>
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              {{ trans('Privacy') }}
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <Link
                :href="privacyUrl"
                class="font-medium text-accent hover:underline"
              >
                {{ trans('Show the privacy page') }}
              </Link>
            </dd>
          </div>
          <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
            <dt class="text-sm font-medium text-content-muted">
              {{ trans('Legal notices') }}
            </dt>
            <dd class="mt-1 text-sm text-content sm:mt-0 sm:col-span-2">
              <Link
                :href="legalNoticesUrl"
                class="font-medium text-accent hover:underline"
              >
                {{ trans('Show the legal notices') }}
              </Link>
            </dd>
          </div>
        </dl>
      </div>
    </Card>

    <Button
      :href="logoutUrl"
      method="post"
    >
      {{ trans('Logout') }}
    </Button>
  </div>
</template>

<script setup>
import {computed, ref, watch} from "vue";
import { Link, useForm, usePage } from "@inertiajs/vue3";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import SelectComponent from "@/Shared/Components/SelectComponent.vue";
import ThemeSwitcher from "@/Shared/Components/ThemeSwitcher.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";
import { useTranslations } from "@/composables/useTranslations";
import { localeName } from "@/i18n/localeName";
import LogoutController from "@/actions/Seatplus/Web/Http/Controllers/Auth/LogoutController";
import LegalNoticesController from "@/actions/Seatplus/Web/Http/Controllers/LegalNoticesController";
import { update as postLocale } from "@/actions/Seatplus/Web/Http/Controllers/LocaleController";
import { show as showPrivacy } from "@/actions/Seatplus/Web/Http/Controllers/PrivacyController";
import SwitchMainCharacterController from "@/actions/Seatplus/Auth/Http/Controllers/SwitchMainCharacterController";

const { trans } = useTranslations();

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

const privacyUrl = showPrivacy.url()
const legalNoticesUrl = LegalNoticesController.url()

const logoutUrl = LogoutController.url()

// The redirect back brings the texts of the new language, no full page reload needed.
const updateLocale = () => {
    localeForm.post(postLocale.url(), {
        preserveScroll: true,
    })
}
</script>
