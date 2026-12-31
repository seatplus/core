<template>
  <OnboardingPanel :title="trans('Add Characters')">
    <template #description>
      <p>{{ trans('Please add all characters you want to track. You can add more later.') }}</p>
    </template>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <a
        v-if="!$page.props.user.data.impersonating"
        :href="ssoUrl"
        class="flex items-center gap-4 rounded-lg border-2 border-dashed border-line-strong p-4 text-lg leading-6 font-medium text-content transition-colors duration-150 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus sm:col-span-2"
      >
        <UserPlusIcon
          class="h-10 w-10 shrink-0 text-content-subtle"
          aria-hidden="true"
        />
        {{ trans('Add another character') }}
      </a>
      <EntityByIdBlock
        v-for="character in characters"
        :id="character.character_id"
        :key="character.character_id"
        class="min-h-20 rounded-lg border border-line p-4"
      />
    </div>

    <template #footer>
      <slot />
    </template>
  </OnboardingPanel>
</template>

<script setup>
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import OnboardingPanel from "@/Pages/Onboarding/OnboardingPanel.vue";
import { UserPlusIcon } from "@heroicons/vue/24/outline";
import RedirectSSOController from "@/actions/Seatplus/Auth/Http/Controllers/Auth/RedirectSSOController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

defineProps({
    characters: {
        type: Array,
        required: true,
    },
});

const ssoUrl = RedirectSSOController.url();
</script>
