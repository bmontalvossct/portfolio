<script setup>
import { computed } from 'vue';

const props = defineProps({
    activity: { type: Object, default: null },
    loading: { type: Boolean, default: false },
});
const dateFormatter = new Intl.DateTimeFormat('en', { dateStyle: 'long', timeZone: 'UTC' });
const monthFormatter = new Intl.DateTimeFormat('en', { month: 'short', timeZone: 'UTC' });

// Format each date once when activity changes, independently of other page interactions.
const weeks = computed(() => (props.activity?.weeks || []).map((week, index, allWeeks) => {
    const month = week.start_date?.slice(0, 7);
    const showMonth = month && (index === 0 || month !== allWeeks[index - 1].start_date?.slice(0, 7));
    return {
        ...week,
        monthLabel: showMonth ? monthFormatter.format(new Date(`${week.start_date}T00:00:00Z`)) : '',
        days: week.days.map((day) => {
            const date = new Date(`${day.date}T00:00:00Z`);
            return {
                ...day,
                label: `${dateFormatter.format(date)}: ${day.level === 0 ? 'no contributions' : `contribution activity level ${day.level} of 4`}`,
                gridRow: date.getUTCDay() + 2,
            };
        }),
    };
}));
const hasActivity = computed(() => props.activity && props.activity.source !== 'empty' && weeks.value.length);
const totalLabel = computed(() => props.activity?.total?.toLocaleString());
</script>

<template>
    <template v-if="hasActivity">
        <p class="github-summary"><strong v-if="totalLabel !== null && totalLabel !== undefined">{{ totalLabel }} contributions</strong><span v-else>Contribution activity</span><span v-if="activity.source === 'snapshot'"> · Historical snapshot</span></p>
        <div class="github-scroll" tabindex="0" aria-label="GitHub contribution calendar; scroll horizontally to see all dates">
            <div class="github-calendar" aria-label="Daily GitHub contribution activity">
                <div v-for="week in weeks" :key="week.start_date" class="github-week">
                    <span class="github-month" aria-hidden="true">{{ week.monthLabel }}</span>
                    <span v-for="day in week.days" :key="day.date" class="github-day" :class="`github-level-${day.level}`" :style="{ gridRow: day.gridRow }" role="img" :aria-label="day.label" :title="day.label"></span>
                </div>
            </div>
        </div>
        <div class="github-legend" aria-hidden="true"><span>Less</span><i v-for="level in 5" :key="level" class="github-day" :class="`github-level-${level - 1}`"></i><span>More</span></div>
    </template>
    <p v-else class="github-unavailable" role="status">{{ loading ? 'Updating GitHub activity…' : 'GitHub activity is currently unavailable.' }}</p>
</template>

<style scoped>
.github-summary, .github-unavailable { color: var(--profile-500); margin-top: 12px; }
.github-summary { margin-top: 28px; }
.github-summary strong { color: var(--profile-ink); font-weight: 600; }
.github-scroll { margin-top: 20px; overflow-x: auto; padding: 4px 0 12px; }
.github-scroll:focus-visible { outline: 2px solid var(--accent-primary); outline-offset: 4px; }
.github-calendar { display: flex; gap: 4px; width: max-content; }
.github-week { display: grid; grid-template-rows: 20px repeat(7, 12px); grid-template-columns: 12px; gap: 4px; }
.github-month { font-size: 11px; color: var(--profile-500); white-space: nowrap; }
.github-day { display: block; width: 12px; height: 12px; border-radius: 2px; background: #dce5df; }
.github-level-1 { background: #9be9a8; } .github-level-2 { background: #40c463; } .github-level-3 { background: #30a14e; } .github-level-4 { background: #216e39; }
:global([data-theme='dark'] .github-level-0) { background: #26332b; }
.github-legend { display: flex; align-items: center; justify-content: flex-end; gap: 4px; color: var(--profile-500); font-size: 12px; }
.github-legend span:first-child { margin-right: 4px; } .github-legend span:last-child { margin-left: 4px; }
</style>
