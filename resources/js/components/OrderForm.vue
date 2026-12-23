<script setup>
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
    menuItems: { type: Array, required: true },
    availability: { type: Array, required: true },
    itemAvailability: { type: Array, default: () => [] },
    quantities: { type: Object, required: true },
    selectedDate: { type: String, required: true },
    selectedSlot: { type: String, required: true },
    minDate: { type: String, required: true },
    maxDate: { type: String, required: true },
    maxItems: { type: Number, required: true },
    maxQuantity: { type: Number, required: true },
    storeUrl: { type: String, required: true },
    availabilityUrl: { type: String, required: true },
    csrfToken: { type: String, required: true },
});

const date = ref(props.selectedDate);
const slot = ref(props.selectedSlot);
const quantities = ref({ ...props.quantities });
const availability = ref(props.availability);
const itemAvailability = ref(props.itemAvailability);
const loading = ref(false);
const loadError = ref('');

const slotInfo = computed(
    () => availability.value.find((entry) => entry.slot === slot.value) ?? null,
);

const selected = computed(() =>
    props.menuItems
        .filter((item) => (quantities.value[item.id] ?? 0) > 0)
        .map((item) => ({ item, quantity: quantities.value[item.id] })),
);

const totalQuantity = computed(() =>
    selected.value.reduce((sum, entry) => sum + entry.quantity, 0),
);

const totalAmount = computed(() =>
    selected.value.reduce((sum, entry) => sum + entry.item.price * entry.quantity, 0),
);

const grouped = computed(() => {
    const groups = new Map();

    for (const item of props.menuItems) {
        if (!groups.has(item.category)) {
            groups.set(item.category, []);
        }
        groups.get(item.category).push(item);
    }

    return [...groups.entries()];
});

const overItemLimit = computed(() => selected.value.length > props.maxItems);
const overSlotLimit = computed(
    () => slotInfo.value !== null && totalQuantity.value > slotInfo.value.remaining,
);

const itemLimits = computed(
    () => new Map(itemAvailability.value.map((entry) => [entry.id, entry])),
);

function remainingFor(id) {
    return itemLimits.value.get(id)?.remaining ?? null;
}

function maxFor(id) {
    const remaining = remainingFor(id);

    return remaining === null ? props.maxQuantity : Math.min(props.maxQuantity, remaining);
}

const overDailyLimit = computed(() =>
    selected.value.some((entry) => {
        const remaining = remainingFor(entry.item.id);

        return remaining !== null && entry.quantity > remaining;
    }),
);

function clampQuantities() {
    const clamped = { ...quantities.value };

    for (const id of Object.keys(clamped)) {
        clamped[id] = Math.max(0, Math.min(maxFor(Number(id)), clamped[id] ?? 0));
    }

    quantities.value = clamped;
}

const canSubmit = computed(
    () =>
        slotInfo.value !== null &&
        slotInfo.value.bookable &&
        totalQuantity.value > 0 &&
        !overItemLimit.value &&
        !overSlotLimit.value &&
        !overDailyLimit.value &&
        !loading.value,
);

function setQuantity(id, value) {
    const next = Math.max(0, Math.min(maxFor(id), Number(value) || 0));
    quantities.value = { ...quantities.value, [id]: next };
}

function pickDefaultSlot() {
    if (slot.value && slotInfo.value?.bookable) {
        return;
    }

    const first = availability.value.find((entry) => entry.bookable && entry.remaining > 0);
    slot.value = first ? first.slot : '';
}

async function refreshAvailability() {
    loading.value = true;
    loadError.value = '';
    slot.value = '';

    try {
        const response = await fetch(
            `${props.availabilityUrl}?date=${encodeURIComponent(date.value)}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        if (!response.ok) {
            throw new Error(`availability request failed: ${response.status}`);
        }

        const data = await response.json();
        availability.value = data.availability;
        itemAvailability.value = data.items ?? [];
        clampQuantities();
        pickDefaultSlot();
    } catch (error) {
        loadError.value = '残枠情報を取得できませんでした。時間をおいて再度お試しください。';
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    clampQuantities();
    pickDefaultSlot();
});

watch(date, refreshAvailability);
</script>

<template>
    <form method="POST" :action="storeUrl" class="mt-4 space-y-5">
        <input type="hidden" name="_token" :value="csrfToken">

        <div v-for="(entry, index) in selected" :key="entry.item.id">
            <input type="hidden" :name="`items[${index}][menu_item_id]`" :value="entry.item.id">
            <input type="hidden" :name="`items[${index}][quantity]`" :value="entry.quantity">
        </div>

        <div class="rounded border border-slate-200 bg-white p-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium" for="pickup-date">受取日</label>
                    <input id="pickup-date" v-model="date" type="date" name="pickup_date"
                           :min="minDate" :max="maxDate" required
                           class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                </div>

                <div>
                    <label class="block text-sm font-medium" for="pickup-slot">受取時間</label>
                    <select id="pickup-slot" v-model="slot" name="pickup_slot" required
                            class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                        <option value="" disabled>選択してください</option>
                        <option v-for="entry in availability" :key="entry.slot" :value="entry.slot"
                                :disabled="!entry.bookable || entry.remaining === 0">
                            {{ entry.slot }}（残り {{ entry.remaining }} / {{ entry.capacity }}）{{ entry.bookable ? '' : '・締切超過' }}
                        </option>
                    </select>
                </div>
            </div>

            <p v-if="loading" class="mt-3 text-sm text-slate-500">残枠を読み込み中…</p>
            <p v-else-if="loadError" class="mt-3 text-sm text-red-700">{{ loadError }}</p>
            <p v-else-if="slotInfo" class="mt-3 text-sm text-slate-600">
                {{ slotInfo.slot }} の残り枠は {{ slotInfo.remaining }} 個（上限 {{ slotInfo.capacity }} 個）です。
            </p>
            <p v-else class="mt-3 text-sm text-red-700">
                選択できる時間帯がありません。別の日付をお試しください。
            </p>
        </div>

        <div class="overflow-hidden rounded border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead class="bg-slate-100 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-2 font-medium">商品</th>
                        <th class="px-4 py-2 text-right font-medium">価格</th>
                        <th class="px-4 py-2 text-right font-medium">数量</th>
                        <th class="px-4 py-2 text-right font-medium">小計</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="([category, items]) in grouped" :key="category">
                        <tr class="border-t border-slate-200 bg-slate-50">
                            <th class="px-4 py-2 text-left text-sm font-semibold text-slate-700" colspan="4">
                                {{ category }}
                            </th>
                        </tr>
                        <tr v-for="item in items" :key="item.id" class="border-t border-slate-100 align-middle">
                            <td class="px-4 py-2">
                                <div class="flex items-start gap-3">
                                    <img v-if="item.photo_url" :src="item.photo_url" :alt="item.name"
                                         class="h-12 w-12 rounded border border-slate-200 object-cover">
                                    <span v-else
                                          class="inline-flex h-12 w-12 items-center justify-center rounded border border-slate-200 bg-slate-100 text-xs font-semibold text-slate-400">
                                        {{ item.name.charAt(0) }}
                                    </span>
                                    <div>
                                        <span class="font-medium">{{ item.name }}</span>
                                        <span v-if="item.description" class="block text-xs text-slate-500">
                                            {{ item.description }}
                                        </span>
                                        <span v-if="remainingFor(item.id) !== null" class="mt-1 block text-xs"
                                              :class="remainingFor(item.id) === 0 ? 'font-medium text-red-700' : 'text-slate-500'">
                                            本日 残り {{ remainingFor(item.id) }} / 上限 {{ itemLimits.get(item.id).daily_limit }} 個
                                            <template v-if="remainingFor(item.id) === 0">（受付終了）</template>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ item.price.toLocaleString() }} 円</td>
                            <td class="px-4 py-2 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" aria-label="数量を減らす"
                                            class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-100"
                                            @click="setQuantity(item.id, (quantities[item.id] ?? 0) - 1)">
                                        −
                                    </button>
                                    <input type="number" :value="quantities[item.id] ?? 0" min="0" :max="maxFor(item.id)"
                                           class="w-16 rounded border border-slate-300 px-2 py-1 text-right"
                                           @input="setQuantity(item.id, $event.target.value)">
                                    <button type="button" aria-label="数量を増やす"
                                            class="rounded border border-slate-300 px-2 py-1 hover:bg-slate-100"
                                            @click="setQuantity(item.id, (quantities[item.id] ?? 0) + 1)">
                                        +
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ ((quantities[item.id] ?? 0) * item.price).toLocaleString() }} 円
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 text-sm">
            <p v-if="overItemLimit" class="text-red-700">
                1 回の予約で注文できる商品は {{ maxItems }} 品までです。
            </p>
            <p v-else-if="overSlotLimit" class="text-red-700">
                選択した時間帯の残り枠（{{ slotInfo.remaining }} 個）を超える数量です。
            </p>
            <p v-else-if="overDailyLimit" class="text-red-700">
                1 日注文上限を超える数量は予約できません。該当商品の「本日 残り」に合わせてください。
            </p>

            <dl class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div>
                    <dt class="text-slate-500">選択品数</dt>
                    <dd class="font-medium">{{ selected.length }} 品</dd>
                </div>
                <div>
                    <dt class="text-slate-500">合計個数</dt>
                    <dd class="font-medium">{{ totalQuantity }} 個</dd>
                </div>
                <div>
                    <dt class="text-slate-500">合計金額</dt>
                    <dd class="font-medium tabular-nums">{{ totalAmount.toLocaleString() }} 円</dd>
                </div>
                <div>
                    <dt class="text-slate-500">注文上限</dt>
                    <dd class="text-slate-600">{{ maxItems }} 品 / 1 商品 {{ maxQuantity }} 個</dd>
                </div>
            </dl>

            <button type="submit" :disabled="!canSubmit"
                    class="mt-4 w-full rounded bg-sky-600 px-4 py-2 font-medium text-white hover:bg-sky-700 disabled:cursor-not-allowed disabled:bg-slate-300">
                この内容で予約する
            </button>
        </div>
    </form>
</template>


