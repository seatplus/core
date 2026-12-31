<template>
  <div
    class="divide-y divide-line overflow-y-auto"
    data-below-heading
  >
    <!-- Owned: the user's own characters/corps, loaded immediately -->
    <section>
      <SectionHeading
        :level="3"
        size="small"
        class="px-6 py-3"
      >
        {{ isCorporationScope ? trans('Your corporations') : trans('Your characters') }}
      </SectionHeading>
      <DispatchEntityList
        :params="ownedParams"
        :empty-text="isCorporationScope ? trans('no corporations you own are eligible') : trans('no characters you own are eligible')"
      />
    </section>

    <!-- Affiliated: everything else the user may manage, fetched only when expanded -->
    <Disclosure as="section">
      <DisclosureButton class="group flex w-full cursor-pointer items-center justify-between px-6 py-3 text-xs font-medium uppercase tracking-wide text-content-muted hover:bg-surface-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus">
        {{ isCorporationScope ? trans('Affiliated corporations') : trans('Affiliated characters') }}
        <ChevronDownIcon
          class="h-4 w-4 transition-transform group-aria-expanded:rotate-180"
          aria-hidden="true"
        />
      </DisclosureButton>
      <DisclosurePanel>
        <DispatchEntityList
          :params="affiliatedParams"
          :empty-text="trans('no affiliated entities')"
        />
      </DisclosurePanel>
    </Disclosure>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { Disclosure, DisclosureButton, DisclosurePanel } from "@headlessui/vue";
import { usePage } from "@inertiajs/vue3";
import { ChevronDownIcon } from "@heroicons/vue/24/outline";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import DispatchEntityList from "./DispatchEntityList.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const page = usePage();

const dispatchTransferObject = computed(
    () => page.props.dispatch_transfer_object ?? page.props.dispatchTransferObject
);
const isCorporationScope = computed(
    () => (dispatchTransferObject.value?.required_corporation_role ?? []).length > 0
);
const ownedParams = computed(() => ({ ...dispatchTransferObject.value, ownership: 'owned' }));
const affiliatedParams = computed(() => ({ ...dispatchTransferObject.value, ownership: 'affiliated' }));
</script>
