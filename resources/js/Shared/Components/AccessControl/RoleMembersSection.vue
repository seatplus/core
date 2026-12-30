<template>
  <section class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <h2 class="text-base font-semibold text-content">
      {{ trans('web::access_control.sections.members') }}
    </h2>

    <div
      v-if="canAdd"
      class="mt-3"
    >
      <UserPicker @select="(userId) => actions.addMember(roleId, userId)" />
    </div>

    <ul
      v-if="members.length"
      class="mt-3 divide-y divide-line"
    >
      <MemberRow
        v-for="member in members"
        :key="member.user_id"
        :member="member"
      >
        <Button
          button-size="small"
          :is-inertia-button="false"
          class="text-danger-content"
          @click="actions.removeMember(roleId, member.user_id)"
        >
          {{ trans('web::access_control.actions.remove_member') }}
        </Button>
      </MemberRow>
    </ul>
    <p
      v-else
      class="mt-3 text-sm text-content-muted"
    >
      {{ trans('web::access_control.moderate.no_members') }}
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
    members: {
        type: Array,
        default: () => [],
    },
    canAdd: {
        type: Boolean,
        default: false,
    },
});

const actions = useRoleActions();
const { trans } = useTranslations();
</script>
