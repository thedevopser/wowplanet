<template>
    <div data-role="list" :aria-busy="String(busy)" class="transition-opacity duration-fast" :class="{ 'opacity-60': busy }">
        <table class="hidden w-full text-sm lg:table" :aria-labelledby="labelledby">
            <thead>
                <tr class="border-b border-default text-left text-xs text-muted">
                    <th scope="col" class="py-2 pr-4 font-medium">Élément</th>
                    <th v-for="column in columns" :key="column.key" scope="col" class="py-2 pr-4 font-medium last:pr-0">{{ column.label }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="item in items" :key="keyOf(item)" class="border-b border-default text-default last:border-0">
                    <td class="py-2.5 pr-4"><ExpansionReportElement :element="item" /></td>
                    <td v-for="column in columns" :key="column.key" class="py-2.5 pr-4 last:pr-0" :class="column.class"><slot :name="column.key" :item="item" /></td>
                </tr>
            </tbody>
        </table>

        <ul class="divide-y divide-default lg:hidden" :aria-labelledby="labelledby">
            <li v-for="item in items" :key="keyOf(item)" class="space-y-2 py-3 text-sm text-default">
                <ExpansionReportElement :element="item" />
                <dl class="grid grid-cols-[auto_1fr] items-baseline gap-x-3 gap-y-1">
                    <template v-for="column in columns" :key="column.key">
                        <dt class="text-subtle" :class="{ 'col-span-2': column.wide }">{{ column.label }}</dt>
                        <dd :class="[column.class, { 'col-span-2': column.wide }]"><slot :name="column.key" :item="item" /></dd>
                    </template>
                </dl>
            </li>
        </ul>
    </div>
</template>

<script setup>
import ExpansionReportElement from './ExpansionReportElement.vue';

defineProps({
    items: { type: Array, required: true },
    // Each one names the slot that fills it. A wide one takes the whole line on a small screen.
    columns: { type: Array, required: true },
    labelledby: { type: String, required: true },
    busy: { type: Boolean, default: false },
});

const keyOf = (item) => `${item.type}-${item.id}`;
</script>
