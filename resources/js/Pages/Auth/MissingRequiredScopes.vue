<template>
  <div class="px-4 sm:px-0">
    <AppHead :app-title="trans('Missing Characters ESI Scopes')" />
    <div class="text-center sm:mx-auto sm:w-full sm:max-w-md">
      <h1 class="text-3xl leading-9 font-extrabold text-content">
        {{ trans('web::missing_required_scopes.title') }}
      </h1>
      <p class="mt-2 text-sm leading-5 text-content-secondary">
        {{ trans('web::missing_required_scopes.description') }}
      </p>
      <p
        v-if="$page.props.user.data.impersonating"
        class="mt-2 text-sm leading-5 font-medium text-content"
      >
        {{ trans('web::missing_required_scopes.impersonating') }}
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
