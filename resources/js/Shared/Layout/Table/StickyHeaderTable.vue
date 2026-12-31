<template>
  <div 
    :class="gridClass"
    class="hidden z-10 sticky top-0 border-t border-b border-line bg-surface-muted text-sm font-medium text-content-muted @3xl:grid @3xl:gap-1 grid-flow-row"
  >
    <div
      v-for="(title, index) in columns"
      :key="index"
      class="px-6 py-1"
    >
      <span :class="{'sr-only' : title.srOnly}">{{ title.label }}</span>
    </div>
  </div>
  <ul
    :id="bodyId"
    class="divide-y divide-line"
  >
    <slot
      :columns="columns"
    />
  </ul>
</template>

<script>
import {useValidateObject} from "@/Functions/useValidateObject";

var schema = {
    title: value => _.isString(value),
    mobileColumnSpan: value => _.isUndefined(value) ? true : _.isInteger(value) && (2 <= value <= 12),
    srOnly: value => _.isUndefined(value) ? true : _.isBoolean(value)
}

schema.title.required = true
</script>

<script setup>
import {computed} from "vue";

const props = defineProps({
    headerTitles: {
        required: true,
        type: Array,
        validator: titles => _.chain(titles)
            .map(title => _.isObject(title) ? useValidateObject(title, schema) : _.isString(title))
            .filter()
            .value()
            .length> 0
    },
    // The tracks of the header, which every row repeats, for a container of at least 3xl.
    gridClass: {
        required: true,
        type: String,
    },
    // Optional id for the row <ul> so an <InfiniteScroll items-element> can target it.
    bodyId: {
        required: false,
        type: String,
        default: null,
    }
});

const columns = computed(() => _.map(props.headerTitles, function (title) {
    return {
        mobileColumnSpan: _.get(title, 'singleRowElement', false) ? 2 : 1,
        label: _.get(title, 'title', title),
        srOnly: _.get(title, 'srOnly', false),
    }
}))
</script>
