<template>
  <div class="space-y-6">
    <PageHeader :page-title="trans('Server Settings')" />

    <HorizonStats />
    <Commands />

    <Card :padded="false">
      <div class="border-b border-line px-4 pt-5 sm:px-6">
        <SectionHeading>
          {{ trans('Available Settings') }}
          <template
            v-if="page.props.seatplusVersion"
            #actions
          >
            <span class="truncate text-sm text-content-muted">
              {{ trans('Seatplus :version', { version: page.props.seatplusVersion }) }}
            </span>
          </template>
        </SectionHeading>
        <SelectField
          :label="trans('Settings')"
          hide-label
          class="mt-3 mb-4 sm:hidden"
          :model-value="activeTab?.route"
          @update:model-value="visitTab"
        >
          <option
            v-for="navTab in navTabs"
            :key="navTab.route"
            :value="navTab.route"
          >
            {{ tabName(navTab.name) }}
          </option>
        </SelectField>
        <nav
          :aria-label="trans('Settings')"
          class="-mb-px hidden gap-8 sm:flex"
        >
          <Link
            v-for="navTab in navTabs"
            :key="navTab.route"
            :href="navTab.url"
            preserve-scroll
            class="group inline-flex items-center gap-2 border-b-2 px-1 py-4 text-sm leading-5 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
            :class="navTab === activeTab ? 'border-accent-solid text-accent' : 'border-transparent text-content-muted hover:border-line-strong hover:text-content-secondary'"
            :aria-current="navTab === activeTab ? 'page' : undefined"
          >
            <component
              :is="OutlineHeroicons[navTab.icon]"
              v-if="OutlineHeroicons[navTab.icon]"
              class="h-5 w-5"
              :class="{ 'text-content-subtle group-hover:text-content-muted': navTab !== activeTab }"
              aria-hidden="true"
            />
            {{ tabName(navTab.name) }}
          </Link>
        </nav>
      </div>
      <div data-below-heading>
        <slot />
      </div>
      <div
        v-if="$slots.footer"
        class="border-t border-line px-4 py-4 sm:px-6"
      >
        <slot name="footer" />
      </div>
    </Card>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { Link, router, usePage } from '@inertiajs/vue3'
import * as OutlineHeroicons from "@heroicons/vue/24/outline"
import Commands from "@/Pages/Configuration/Commands.vue"
import PageHeader from "@/Shared/Layout/PageHeader.vue"
import Card from "@/Shared/Layout/Cards/Card.vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import HorizonStats from "./HorizonStats.vue"
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const page = usePage()

const navTabs = computed(() => page.props.settingsNavigation ?? [])

// activeSidebarElement is "server.settings" on every settings page, so only the URL tells the tabs apart.
const activeTab = computed(() => navTabs.value.find(navTab => pathOf(navTab.url) === pathOf(page.url)))

// A plugin can add a tab and brings the translation of its name.
function tabName(name) {
    return {
        'User List': trans('User List'),
        'SSO Setting': trans('SSO Setting'),
        'Schedules': trans('Schedules'),
        'Privacy': trans('Privacy'),
    }[name] ?? trans(name)
}

function pathOf(url) {
    return new URL(url, window.location.origin).pathname
}

function visitTab(route) {
    router.visit(navTabs.value.find(navTab => navTab.route === route).url, { preserveScroll: true })
}
</script>
