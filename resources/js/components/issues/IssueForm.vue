<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import IssueController from '@/actions/App/Http/Controllers/IssueController';
import InputError from '@/components/InputError.vue';
import type { IssueDetail, IssueFormOptions } from '@/types/issue';

/**
 * 課題の作成・編集フォーム。タイトルと状態だけが必須で、ほかは空欄のまま保存できる（NULL のまま）。
 * 状態は既定値を置かず、明示して選んでもらう。編集のときは読んだ revision を一緒に送る。
 */
const props = defineProps<{
    options: IssueFormOptions;
    /** 編集する課題（作成のときは省く） */
    issue?: IssueDetail;
    /** 作成のときの親の初期値（子の課題を足すとき） */
    defaultParentId?: string | null;
}>();

const emit = defineEmits<{ saved: []; cancel: [] }>();

const form = useForm({
    title: props.issue?.title ?? '',
    status: props.issue?.status ?? '',
    parent_issue_id: props.issue?.parentId ?? props.defaultParentId ?? '',
    life_area_id: props.issue?.lifeArea?.id ?? '',
    goal_id: props.issue?.goal?.id ?? '',
    starts_on: props.issue?.startsOn ?? '',
    due_on: props.issue?.dueOn ?? '',
    priority: props.issue?.priority ?? '',
    estimate_minutes:
        props.issue?.estimateMinutes === null ||
        props.issue?.estimateMinutes === undefined
            ? ''
            : String(props.issue.estimateMinutes),
    description: props.issue?.description ?? '',
    revision: props.issue?.revision ?? null,
});

function submit(): void {
    // 空欄は「未指定」として null で送る（0 や既定値で埋めない）。
    form.transform((data) => ({
        ...Object.fromEntries(
            Object.entries(data).map(([key, value]) => [
                key,
                value === '' ? null : value,
            ]),
        ),
        ...(props.issue ? {} : { revision: undefined }),
    }));

    const options = {
        preserveScroll: true,
        onSuccess: () => emit('saved'),
    };

    if (props.issue) {
        form.patch(IssueController.update.url(props.issue.id), options);
    } else {
        form.post(IssueController.store.url(), options);
    }
}
</script>

<template>
    <form class="space-y-4 text-sm" @submit.prevent="submit">
        <label class="block">
            <span class="font-semibold">タイトル（必須）</span>
            <input
                v-model="form.title"
                type="text"
                maxlength="255"
                required
                class="cd-issue-field mt-1 block w-full px-3 py-2"
                data-test="issue-title"
            />
            <InputError class="mt-1" :message="form.errors.title" />
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="font-semibold">状態（必須）</span>
                <select
                    v-model="form.status"
                    required
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                    data-test="issue-status"
                >
                    <option value="" disabled>選んでください</option>
                    <option
                        v-for="status in options.statuses"
                        :key="status.value"
                        :value="status.value"
                    >
                        {{ status.label }}
                    </option>
                </select>
                <InputError class="mt-1" :message="form.errors.status" />
            </label>

            <label class="block">
                <span class="font-semibold">親の課題</span>
                <select
                    v-model="form.parent_issue_id"
                    :disabled="!options.canHaveParent"
                    class="cd-issue-field mt-1 block w-full px-3 py-2 disabled:opacity-60"
                    data-test="issue-parent"
                >
                    <option value="">なし</option>
                    <option
                        v-for="parent in options.parents"
                        :key="parent.id"
                        :value="parent.id"
                    >
                        {{ parent.label }}
                    </option>
                </select>
                <span
                    v-if="!options.canHaveParent"
                    class="mt-1 block text-xs text-[var(--cd-issue-sub)]"
                    >子の課題を持つので、ほかの課題の子にはできません（2
                    階層まで）。</span
                >
                <InputError
                    class="mt-1"
                    :message="form.errors.parent_issue_id"
                />
            </label>

            <label class="block">
                <span class="font-semibold">カテゴリー</span>
                <select
                    v-model="form.life_area_id"
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                >
                    <option value="">未分類</option>
                    <option
                        v-for="area in options.lifeAreas"
                        :key="area.id"
                        :value="area.id"
                    >
                        {{ area.name }}
                    </option>
                </select>
                <InputError class="mt-1" :message="form.errors.life_area_id" />
            </label>

            <label class="block">
                <span class="font-semibold">目標</span>
                <select
                    v-model="form.goal_id"
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                >
                    <option value="">なし</option>
                    <option
                        v-for="goal in options.goals"
                        :key="goal.id"
                        :value="goal.id"
                    >
                        {{ goal.name }}
                    </option>
                </select>
                <InputError class="mt-1" :message="form.errors.goal_id" />
            </label>

            <label class="block">
                <span class="font-semibold">開始日</span>
                <input
                    v-model="form.starts_on"
                    type="date"
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                />
                <InputError class="mt-1" :message="form.errors.starts_on" />
            </label>

            <label class="block">
                <span class="font-semibold">期日</span>
                <input
                    v-model="form.due_on"
                    type="date"
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                />
                <InputError class="mt-1" :message="form.errors.due_on" />
            </label>

            <label class="block">
                <span class="font-semibold">優先度</span>
                <input
                    v-model="form.priority"
                    type="text"
                    maxlength="30"
                    placeholder="例: A（空欄なら未指定）"
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                />
                <InputError class="mt-1" :message="form.errors.priority" />
            </label>

            <label class="block">
                <span class="font-semibold">見積（分）</span>
                <input
                    v-model="form.estimate_minutes"
                    type="number"
                    min="0"
                    inputmode="numeric"
                    placeholder="空欄なら未指定"
                    class="cd-issue-field mt-1 block w-full px-3 py-2"
                />
                <InputError
                    class="mt-1"
                    :message="form.errors.estimate_minutes"
                />
            </label>
        </div>

        <label class="block">
            <span class="font-semibold">説明</span>
            <textarea
                v-model="form.description"
                rows="5"
                class="cd-issue-field mt-1 block w-full px-3 py-2"
            />
            <InputError class="mt-1" :message="form.errors.description" />
        </label>

        <p
            v-if="form.errors.revision"
            role="alert"
            class="text-[var(--cd-sem-over)]"
        >
            {{ form.errors.revision }}
        </p>

        <div class="flex flex-wrap gap-3">
            <button
                type="submit"
                :disabled="form.processing"
                class="cd-issue-button rounded-md px-4 py-2 font-semibold disabled:opacity-60"
                data-test="issue-save"
            >
                {{ issue ? '保存する' : '作成する' }}
            </button>
            <button
                type="button"
                class="rounded-md px-4 py-2 text-[var(--cd-issue-sub)] hover:underline"
                @click="emit('cancel')"
            >
                やめる
            </button>
        </div>
    </form>
</template>
