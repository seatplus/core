<template>
  <section class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <h2 class="text-base font-semibold text-content">
      {{ trans('web::access_control.sections.moderators') }}
    </h2>

    <div
      v-if="canManage"
      class="mt-3"
    >
      <UserPicker @select="(userId) => actions.addModerator(roleId, userId)" />
    </div>

    <ul
      v-if="moderators.length"
      class="mt-3 divide-y divide-line"
    >
      <MemberRow
        v-for="moderator in moderators"
        :key="moderator.user_id"
        :member="moderator"
      >
        <Button
          v-if="canManage"
          button-size="small"
          :is-inertia-button="false"
          class="text-danger-content"
          @click="actions.removeModerator(roleId, moderator.user_id)"
        >
          {{ trans('web::access_control.actions.remove_moderator') }}
        </Button>
      </MemberRow>
    </ul>
    <p
      v-else
      class="mt-3 text-sm text-content-muted"
    >
      {{ trans('web::access_control.moderate.no_moderators') }}
    </p>
  </section>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import MemberRow from "./MemberRow.vue";
import UserPicker from "./UserPicker.vue";
import { useRoleActions } from "@/composables/useRoleActions";
import { useTranslations } from "@/composables/useTranslations";

defineProps({
    roleId: {
        type: Number,
        required: true,
    },
    moderators: {
        type: Array,
        default: () => [],
    },
    canManage: {
        type: Boolean,
        default: false,
    },
});

const actions = useRoleActions();
const { trans } = useTranslations();
</script>
