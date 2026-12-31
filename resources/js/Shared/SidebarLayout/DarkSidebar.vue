<template>
  <div class="h-screen flex overflow-hidden bg-surface">
    <!-- sidebar for mobile -->
    <TransitionRoot
      as="template"
      :show="sidebarOpen"
    >
      <Dialog
        as="div"
        static
        :aria-label="trans('Sidebar')"
        class="fixed inset-0 flex z-40 md:hidden"
        :open="sidebarOpen"
        @close="sidebarOpen = false"
      >
        <TransitionChild
          as="template"
          enter="transition-opacity ease-linear duration-300"
          enter-from="opacity-0"
          enter-to="opacity-100"
          leave="transition-opacity ease-linear duration-300"
          leave-from="opacity-100"
          leave-to="opacity-0"
        >
          <DialogOverlay class="fixed inset-0 bg-scrim/75" />
        </TransitionChild>
        <TransitionChild
          as="template"
          enter="transition ease-in-out duration-300 transform"
          enter-from="-translate-x-full"
          enter-to="translate-x-0"
          leave="transition ease-in-out duration-300 transform"
          leave-from="translate-x-0"
          leave-to="-translate-x-full"
        >
          <div class="relative flex-1 flex flex-col max-w-xs w-full bg-sidebar">
            <TransitionChild
              as="template"
              enter="ease-in-out duration-300"
              enter-from="opacity-0"
              enter-to="opacity-100"
              leave="ease-in-out duration-300"
              leave-from="opacity-100"
              leave-to="opacity-0"
            >
              <div class="absolute top-0 right-0 -mr-12 pt-2">
                <!-- hand-built: light on the dark sidebar -->
                <button
                  type="button"
                  class="ml-1 flex cursor-pointer items-center justify-center h-10 w-10 rounded-full focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-solid-content"
                  @click="sidebarOpen = false"
                >
                  <span class="sr-only">{{ trans('Close sidebar') }}</span>
                  <XMarkIcon
                    class="h-6 w-6 text-solid-content"
                    aria-hidden="true"
                  />
                </button>
              </div>
            </TransitionChild>
            <div class="flex-1 h-0 pt-5 pb-4 overflow-y-auto">
              <div class="shrink-0 flex items-center px-4">
                <img
                  class="h-8 w-auto"
                  :src="logo"
                  alt="SeAT plus"
                >
              </div>
              <nav class="mt-5 px-2 space-y-3">
                <div
                  v-for="(category, name) in navigation"
                  :key="name"
                >
                  <h3 class="px-2 text-xs leading-4 font-semibold text-solid-content/70 uppercase tracking-wider">
                    {{ trans(category.name) }}
                  </h3>
                  <div class="space-y-1">
                    <Link
                      v-for="item in category.entries"
                      :key="item.route"
                      :href="item.uri"
                      :aria-current="item.current ? 'page' : undefined"
                      :class="[item.current ? 'bg-sidebar-active text-solid-content' : 'text-solid-content/75 hover:bg-sidebar-raised hover:text-solid-content', 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-solid-content group flex items-center px-2 py-2 text-base font-medium rounded-md']"
                    >
                      <component
                        :is="item.icon"
                        :class="[item.current ? 'text-solid-content/75' : 'text-solid-content/60 group-hover:text-solid-content/75', 'mr-4 shrink-0 h-6 w-6']"
                        aria-hidden="true"
                      />
                      {{ trans(item.name) }}
                    </Link>
                  </div>
                </div>
              </nav>
            </div>
            <div class="shrink-0 flex bg-sidebar-raised p-4">
              <Link
                :href="userSettingsUri"
                class="min-w-0 group block rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid-content"
              >
                <div class="flex items-center">
                  <div>
                    <EveImage
                      tailwind_class="inline-block h-10 w-10 rounded-full"
                      :object="mainCharacter"
                    />
                  </div>
                  <div class="ml-3 min-w-0">
                    <p class="text-base truncate font-medium text-solid-content">
                      {{ mainCharacter.name }}
                    </p>
                    <p class="text-sm font-medium text-solid-content/75 group-hover:text-solid-content">
                      {{ trans('View settings') }}
                    </p>
                  </div>
                </div>
              </Link>
            </div>
          </div>
        </TransitionChild>
        <!-- Keeps room for the close button. -->
        <div class="shrink-0 w-14" />
      </Dialog>
    </TransitionRoot>

    <!-- Static sidebar for desktop -->
    <div class="hidden md:flex md:shrink-0">
      <div class="flex flex-col w-64">
        <div class="flex flex-col h-0 flex-1 bg-sidebar">
          <div class="flex-1 flex flex-col pt-5 pb-4 overflow-y-auto">
            <div class="flex items-center shrink-0 px-4">
              <img
                class="h-8 w-auto"
                :src="logo"
                alt="SeAT plus"
              >
            </div>
            <nav class="mt-5 flex-1 px-2 bg-sidebar space-y-3">
              <template
                v-for="(category, name) in navigation"
                :key="`${name}.${component}`"
              >
                <Link
                  v-if="category.entries.length === 1"
                  :href="category.entries[0].uri"
                  :aria-current="category.entries[0].current ? 'page' : undefined"
                  :class="[category.entries[0].current ? 'bg-sidebar-active text-solid-content' : 'text-solid-content/75 hover:bg-sidebar-raised hover:text-solid-content', 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-solid-content group w-full flex items-center px-2 pr-2 py-2 text-sm font-medium rounded-md']"
                >
                  <component
                    :is="category.entries[0].icon"
                    :class="[category.entries[0].current ? 'text-solid-content/75' : 'text-solid-content/60 group-hover:text-solid-content/75', 'mr-3 shrink-0 h-6 w-6']"
                    aria-hidden="true"
                  />
                  {{ trans(category.entries[0].name) }}
                </Link>
                <Disclosure
                  v-else
                  v-slot="{ open }"
                  :default-open="category.current"
                  as="div"
                  class="space-y-1"
                >
                  <DisclosureButton class="group w-full flex cursor-pointer items-center pr-2 py-2 text-left text-xs font-semibold uppercase tracking-wider rounded-md text-solid-content/70 hover:text-solid-content focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-solid-content">
                    <ChevronRightIcon
                      :class="[{'rotate-90': open}, 'mr-2 shrink-0 h-5 w-5 transition-transform ease-in-out duration-150']"
                      aria-hidden="true"
                    />
                    {{ trans(category.name) }}
                  </DisclosureButton>
                  <DisclosurePanel class="space-y-1">
                    <Link
                      v-for="subItem in category.entries"
                      :key="subItem.route"
                      :href="subItem.uri"
                      :aria-current="subItem.current ? 'page' : undefined"
                      :class="[subItem.current ? 'bg-sidebar-active text-solid-content' : 'text-solid-content/75 hover:bg-sidebar-raised hover:text-solid-content', 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-solid-content group w-full flex items-center pl-10 pr-2 py-2 text-sm font-medium rounded-md']"
                    >
                      <component
                        :is="subItem.icon"
                        :class="[subItem.current ? 'text-solid-content/75' : 'text-solid-content/60 group-hover:text-solid-content/75', 'mr-3 shrink-0 h-6 w-6']"
                        aria-hidden="true"
                      />
                      {{ trans(subItem.name) }}
                    </Link>
                  </DisclosurePanel>
                </Disclosure>
              </template>
            </nav>
          </div>
          <div class="shrink-0 flex bg-sidebar-raised p-4">
            <Link
              :href="userSettingsUri"
              class="min-w-0 w-full group block rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-solid-content"
            >
              <div class="flex items-center">
                <div>
                  <EveImage
                    tailwind_class="inline-block h-9 w-9 rounded-full"
                    :object="mainCharacter"
                  />
                </div>
                <div class="ml-3 min-w-0">
                  <p class="text-sm truncate font-medium text-solid-content">
                    {{ mainCharacter.name }}
                  </p>
                  <p class="text-xs font-medium text-solid-content/75 group-hover:text-solid-content">
                    {{ trans('View settings') }}
                  </p>
                </div>
              </div>
            </Link>
          </div>
        </div>
      </div>
    </div>
    <div class="flex flex-col md:flex-row min-w-0 flex-1 overflow-hidden">
      <div class="md:hidden">
        <div class="flex items-center justify-between bg-sidebar border-b border-line px-4 py-1.5">
          <div>
            <img
              class="h-8 w-auto"
              :src="logo"
              alt="SeAT plus"
            >
          </div>
          <div>
            <!-- hand-built: light on the dark sidebar -->
            <button
              type="button"
              class="-mr-3 h-12 w-12 inline-flex items-center justify-center cursor-pointer rounded-md text-solid-content/75 hover:text-solid-content focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-solid-content"
              @click="sidebarOpen = true"
            >
              <span class="sr-only">{{ trans('Open sidebar') }}</span>
              <Bars3Icon
                class="h-6 w-6"
                aria-hidden="true"
              />
            </button>
          </div>
        </div>
      </div>
      <Toasts class="z-40" />
      <slot />
      <ImpersonatingBanner v-if="$page.props.user.data.impersonating" />
    </div>
  </div>
</template>

<script>
import * as OutlineHeroicons from '@heroicons/vue/24/outline';

export default {
    components: {
        ...OutlineHeroicons
    }
}
</script>

<script setup>
import {computed, ref, watch} from 'vue'
import {
    Dialog,
    DialogOverlay,
    Disclosure,
    DisclosureButton,
    DisclosurePanel,
    TransitionChild,
    TransitionRoot
} from '@headlessui/vue'
import { ChevronRightIcon } from '@heroicons/vue/20/solid'
import {usePage, Link } from "@inertiajs/vue3";
import ImpersonatingBanner from "./ImpersonatingBanner.vue";
import EveImage from "@/Shared/EveImage.vue"
import Toasts from "@/Shared/Toasts/Toasts.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

  const props = defineProps({
      activeSidebarElement: {
          type: String,
          required: false,
          // The server shares the current route name (HandleInertiaRequests) so the
          // sidebar can highlight the active entry without Ziggy's route().current().
          default: () => usePage().props.activeSidebarElement
      },
  })

  const sidebarOpen = ref(false)

  const logo = usePage().props.images.logo
  const userSettingsUri = usePage().props.userSettingsUri
  const main = _.get(usePage().props.user, 'data.mainCharacter')
  const component = usePage().component
  const navigation = ref([])

  const buildNavigation = function () {

      const sidebar = usePage().props.sidebar

      return _.map(sidebar, (category) => {

          let subItems = _.map(category.entries, (entry) => {

              let current = props.activeSidebarElement != null ? props.activeSidebarElement : usePage().props.activeSidebarElement

              return {
                  ...entry,
                  current: current === entry.route
              }

          })

          return {
              name: category.name,
              entries: subItems,
              current: !!_.find(subItems, {current: true})
          }
      })
  }

  const mainCharacter = computed(() => {
      return main != null ? main : {name: trans('unknown'), character_id: null}
  })

  watch(() => props.activeSidebarElement,  () => navigation.value = buildNavigation(), {immediate: true})

</script>

