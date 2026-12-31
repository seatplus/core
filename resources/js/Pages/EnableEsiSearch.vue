<template>
  <div class="px-4 sm:px-0">
    <AppHead :app-title="trans('Add Characters ESI Scopes')" />
    <div class="text-center sm:mx-auto sm:w-full sm:max-w-md">
      <h1 class="text-3xl leading-9 font-extrabold text-content">
        {{ trans('Update characters ESI scopes') }}
      </h1>
      <p class="mt-2 text-sm leading-5 wrap-break-word text-content-secondary">
        {{ trans('In July 2022, CCP removed the public search endpoint. In order to use the search you must provide the esi-search.search_structures.v1 scope to one of your characters. You can freely choose which character you want to provide this scope to.') }}
      </p>
      <p
        v-if="$page.props.user.data.impersonating"
        class="mt-2 text-sm leading-5 font-medium text-content"
      >
        {{ trans('Only the owner of the account can update the scopes.') }}
      </p>
    </div>

    <CharacterUpgradeList
      :characters="characters"
      class="mt-8 sm:mx-auto sm:w-full sm:max-w-md"
    />
    <teleport to="#destination">
      <ImpersonatingBanner v-if="$page.props.user.data.impersonating" />
    </teleport>
  </div>
</template>

<script>
import EmptyLayout from "@/Shared/Layout/AuthLayout/EmptyLayout.vue";

export default {
    layout: EmptyLayout,
}
</script>

<script setup>
import ImpersonatingBanner from "@/Shared/SidebarLayout/ImpersonatingBanner.vue";
import AppHead from "@/Shared/AppHead.vue";
import CharacterUpgradeList from "@/Pages/Auth/CharacterUpgradeList.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

defineProps({
    characters: {
        type: Array,
        required: true
    }
});
</script>
