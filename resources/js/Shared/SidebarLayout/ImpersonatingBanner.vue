<template>
  <div class="pt-20">
    <div
      class="fixed bottom-0 inset-x-0 pb-2 sm:pb-5"
      data-test="impersonating-banner"
    >
      <div class="max-w-(--breakpoint-xl) mx-auto px-2 sm:px-6 lg:px-8">
        <div class="p-2 rounded-lg bg-accent-solid shadow-lg sm:p-3">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0 flex-1 flex items-center">
              <span class="flex shrink-0 p-2 rounded-lg bg-solid-content/15">
                <UserCircleIcon
                  class="h-6 w-6 text-solid-content"
                  aria-hidden="true"
                />
              </span>
              <p class="ml-3 font-medium text-solid-content truncate">
                <span class="md:hidden">{{ trans('Impersonating :name', { name }) }}</span>
                <span class="hidden md:inline">{{ trans('You experience everything exactly as if you were :name.', { name }) }}</span>
              </p>
            </div>
            <div class="shrink-0">
              <!-- hand-built: needs a white focus ring on the accent colour -->
              <Link
                :href="stopUrl"
                method="post"
                as="button"
                type="button"
                :aria-label="trans('Stop impersonation')"
                class="flex w-full cursor-pointer items-center justify-center px-4 py-2 border border-transparent text-sm leading-5 font-medium rounded-md shadow-xs text-content-secondary bg-surface-raised hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid-content transition-colors ease-in-out duration-150"
              >
                {{ trans('Stop') }}
              </Link>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { Link, usePage } from '@inertiajs/vue3';
import { UserCircleIcon } from "@heroicons/vue/24/outline";
import StopImpersonateController from "@/actions/Seatplus/Web/Http/Controllers/Shared/StopImpersonateController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const page = usePage();

const name = computed(() => page.props.user.data.mainCharacter?.name ?? trans('Unknown'))

const stopUrl = computed(() => StopImpersonateController.url())
</script>
