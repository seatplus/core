<template>
  <Card as="section">
    <SectionHeading size="medium">
      {{ trans('web::access_control.sections.members') }}
    </SectionHeading>

    <div
      v-if="canAdd"
      class="mt-3"
    >
      <UserPicker @select="(userId) => actions.addMember(roleId, userId)" />
    </div>

    <ul
      v-if="members.length"
      class="-mx-4 mt-4 -mb-4 divide-y divide-line border-t border-line sm:-mx-6 sm:-mb-6"
    >
      <MemberRow
        v-for="member in members"
        :key="member.user_id"
        :member="member"
      >
        <Button
          variant="danger-secondary"
          button-size="small"
          @click="actions.removeMember(roleId, member.user_id)"
        >
          {{ trans('web::access_control.actions.remove_member') }}
        </Button>
      </MemberRow>
    </ul>
    <EmptyState
      v-else
      class="-mb-4 sm:-mb-6"
      :title="trans('web::access_control.moderate.no_members')"
    />
  </Card>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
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
