<template>
  <MultiColumnLayout>
    <div class="absolute inset-0 py-6 px-4 sm:px-6 lg:px-8">
      <div class="space-y-3">
        <RequiredScopesWarning :dispatch-transfer-object="dispatchTransferObject" />

        <PageHeader :page-title="trans('Character Mails')">
          <template #primary>
            <DispatchUpdateButton />
          </template>
          <template #secondary>
            <EntitySelectionButton />
          </template>
        </PageHeader>

        <!-- MultiColumnLayout shows the aside from xl on, so the list has to stay until then. -->
        <div class="xl:hidden">
          <MobileMailList />
        </div>

        <div class="hidden space-y-3 xl:block">
          <MailRepresentation
            v-if="selectedId"
            :key="selectedId"
            :mail-id="selectedId"
          />
          <EmptyState
            v-else-if="hasMails"
            :title="trans('Select a mail to read it')"
            class="mt-16"
          />
        </div>
      </div>
    </div>
    <template #aside>
      <DesktopMailList v-model:selected-id="selectedId" />
    </template>
  </MultiColumnLayout>
</template>

<script>
export default {
    layout: null,
}
</script>

<script setup>
import { computed, ref } from "vue";
import { usePage } from "@inertiajs/vue3";
import RequiredScopesWarning from "@/Shared/SidebarLayout/RequiredScopesWarning.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import DispatchUpdateButton from "@/Shared/Components/SlideOver/DispatchUpdateButton.vue";
import EntitySelectionButton from "@/Shared/Components/SlideOver/EntitySelectionButton.vue";
import MultiColumnLayout from "@/Shared/SidebarLayout/MultiColumnLayout.vue";
import MailRepresentation from "@/Shared/Components/Mails/MailRepresentation.vue";
import DesktopMailList from "@/Shared/Components/Mails/DesktopMailList.vue";
import MobileMailList from "@/Shared/Components/Mails/MobileMailList.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

defineProps({
    dispatchTransferObject: {
        required: true,
        type: Object
    },
    characterIds: {
        required: true,
        type: Array
    }
});

const page = usePage()

const selectedId = ref(null)
const hasMails = computed(() => page.props.mailHeaders?.data?.length > 0)
</script>
