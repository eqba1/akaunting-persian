<template>
    <div class="adr">
        <button
            ref="trigger"
            type="button"
            class="adr-trigger"
            data-testid="date-range-trigger"
            aria-haspopup="dialog"
            :aria-expanded="open ? 'true' : 'false'"
            :disabled="applying"
            @click="toggle"
        >
            <span class="material-icons adr-trigger-icon" aria-hidden="true">date_range</span>
            <span class="adr-sr">{{ texts.label }}:</span>
            <span class="adr-trigger-text" data-testid="date-range-value">
                <bdi dir="ltr">{{ format(value.start) }}</bdi> ~ <bdi dir="ltr">{{ format(value.end) }}</bdi>
            </span>
        </button>

        <div v-if="open" class="adr-backdrop" :class="{ 'adr-backdrop-sheet': sheet }" aria-hidden="true" @click="cancel"></div>

        <div
            v-if="open"
            ref="panel"
            class="adr-panel"
            :class="{ 'adr-sheet': sheet }"
            :style="panelStyle"
            role="dialog"
            aria-modal="true"
            :aria-label="texts.label"
            data-testid="date-range-panel"
            tabindex="-1"
            @keydown.esc.stop.prevent="cancel"
        >
            <div class="adr-presets" role="group" :aria-label="texts.presets">
                <button
                    v-for="preset in presets"
                    :key="preset.key"
                    type="button"
                    class="adr-chip"
                    :class="{ 'adr-chip-active': isPreset(preset) }"
                    :aria-pressed="isPreset(preset) ? 'true' : 'false'"
                    :data-testid="'date-range-preset-' + preset.key"
                    :disabled="applying"
                    @click="choosePreset(preset)"
                >{{ preset.label }}</button>
            </div>

            <div class="adr-nav">
                <button
                    type="button"
                    class="adr-nav-button"
                    data-testid="date-range-previous-month"
                    :aria-label="texts.previous_month"
                    :disabled="applying || ! canShift(-1)"
                    @click="shift(-1)"
                >
                    <svg class="adr-arrow adr-arrow-back" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M15 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>

                <select v-model.number="viewMonth" class="adr-select" data-testid="date-range-month" :aria-label="texts.month" :disabled="applying">
                    <option v-for="(name, index) in months" :key="index" :value="index + 1">{{ name }}</option>
                </select>

                <select v-model.number="viewYear" class="adr-select" data-testid="date-range-year" :aria-label="texts.year" :disabled="applying">
                    <option v-for="year in years" :key="year" :value="year">{{ digits(year) }}</option>
                </select>

                <button
                    type="button"
                    class="adr-nav-button"
                    data-testid="date-range-next-month"
                    :aria-label="texts.next_month"
                    :disabled="applying || ! canShift(1)"
                    @click="shift(1)"
                >
                    <svg class="adr-arrow adr-arrow-forward" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>

            <table class="adr-grid" data-testid="date-range-grid" :aria-label="months[viewMonth - 1] + ' ' + digits(viewYear)" @mouseleave="hover = null">
                <thead>
                    <tr>
                        <th v-for="(name, index) in orderedWeekdays" :key="index" scope="col">{{ name }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(week, wi) in grid" :key="viewYear + '-' + viewMonth + '-' + wi">
                        <td v-for="(cell, ci) in week" :key="ci">
                            <button
                                v-if="cell"
                                type="button"
                                class="adr-day"
                                :class="dayClasses(cell.iso)"
                                :data-date="cell.iso"
                                :aria-label="dayLabel(cell)"
                                :aria-pressed="isEndpoint(cell.iso) ? 'true' : 'false'"
                                :aria-current="cell.iso === today ? 'date' : null"
                                :disabled="applying"
                                @click="pick(cell.iso)"
                                @mouseenter="hover = cell.iso"
                                @focus="hover = cell.iso"
                            >{{ digits(cell.day) }}</button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <p class="adr-status" data-testid="date-range-status" aria-live="polite">
                <template v-if="draftEmpty">{{ texts.empty }}</template>
                <template v-else-if="draftEnd === null">
                    {{ texts.start }}: <bdi dir="ltr">{{ format(draftStart) }}</bdi> — {{ texts.select_end }}
                </template>
                <template v-else>
                    <bdi dir="ltr">{{ format(draftStart) }}</bdi> ~ <bdi dir="ltr">{{ format(draftEnd) }}</bdi>
                    ({{ digits(draftDays) }} {{ dayWord }})
                </template>
            </p>

            <div class="adr-actions">
                <button type="button" class="adr-button adr-button-ghost" data-testid="date-range-clear" :disabled="applying || draftEmpty" @click="clear">{{ texts.clear }}</button>
                <span class="adr-spacer"></span>
                <button type="button" class="adr-button adr-button-ghost" data-testid="date-range-cancel" :disabled="applying" @click="cancel">{{ texts.cancel }}</button>
                <button type="button" class="adr-button adr-button-primary" data-testid="date-range-apply" :disabled="! canApply" @click="apply">{{ applying ? texts.applying : texts.apply }}</button>
            </div>
        </div>
    </div>
</template>

<script>
import {
    addMonths,
    calendar,
    dayToIso,
    formatIso,
    isValidRange,
    isoToDay,
    monthGrid,
    normalizeRange,
    partsOf,
    rangeLength,
    toPersianDigits,
} from './../plugins/date-range';

const SHEET_BREAKPOINT = 640;
const PANEL_WIDTH = 344;

export default {
    name: 'akaunting-date-range',

    props: {
        // The range the page is showing: {start, end, is_default}, Gregorian 'YYYY-MM-DD'.
        value: { type: Object, required: true },
        presets: { type: Array, default: () => [] },
        calendarName: { type: String, default: 'gregorian' },
        // Month names 1–12 of the active calendar.
        months: { type: Array, required: true },
        // Short weekday names, Sunday first.
        weekdays: { type: Array, required: true },
        persianDigits: { type: Boolean, default: false },
        texts: { type: Object, required: true },
    },

    data() {
        return {
            open: false,
            applying: false,
            draftStart: null,
            draftEnd: null,
            hover: null,
            viewYear: 1,
            viewMonth: 1,
            sheet: false,
            panelStyle: {},
            today: dayToIso(isoToDay(localIsoToday())),
        };
    },

    computed: {
        rtl() {
            return document.documentElement.getAttribute('dir') === 'rtl';
        },

        draftEmpty() {
            return this.draftStart === null && this.draftEnd === null;
        },

        draftDays() {
            return rangeLength({ start: this.draftStart, end: this.draftEnd });
        },

        dayWord() {
            return String(this.texts.days || ':count').replace(':count', '').trim();
        },

        canApply() {
            if (this.applying) {
                return false;
            }

            return this.draftEmpty || isValidRange({ start: this.draftStart, end: this.draftEnd });
        },

        grid() {
            return monthGrid(this.calendarName, this.viewYear, this.viewMonth);
        },

        orderedWeekdays() {
            const start = calendar(this.calendarName).weekStart;

            return this.weekdays.slice(start).concat(this.weekdays.slice(0, start));
        },

        years() {
            const current = this.partsOf(this.today).y;
            const wanted = [current - 15, current + 5, this.viewYear];

            [this.value.start, this.value.end, this.draftStart, this.draftEnd].forEach((iso) => {
                const parts = iso ? this.partsOf(iso) : null;

                if (parts) {
                    wanted.push(parts.y);
                }
            });

            const list = [];

            for (let year = Math.max(...wanted); year >= Math.min(...wanted); year -= 1) {
                list.push(year);
            }

            return list;
        },

        // Day numbers of the hovered preview, used only for highlighting.
        preview() {
            if (this.draftStart === null || this.draftEnd !== null || this.hover === null) {
                return null;
            }

            const range = normalizeRange(this.draftStart, this.hover);

            return range ? [isoToDay(range.start), isoToDay(range.end)] : null;
        },
    },

    beforeDestroy() {
        this.unlisten();
    },

    methods: {
        partsOf(iso) {
            return partsOf(iso, this.calendarName);
        },

        format(iso) {
            return formatIso(iso, this.calendarName, this.persianDigits);
        },

        digits(number) {
            return this.persianDigits ? toPersianDigits(number) : String(number);
        },

        dayLabel(cell) {
            return this.digits(cell.day) + ' ' + this.months[this.viewMonth - 1] + ' ' + this.digits(this.viewYear);
        },

        isEndpoint(iso) {
            return iso === this.draftStart || iso === this.draftEnd;
        },

        isPreset(preset) {
            return preset.start === this.draftStart && preset.end === this.draftEnd;
        },

        dayClasses(iso) {
            const day = isoToDay(iso);
            let inRange = false;

            if (this.draftStart !== null && this.draftEnd !== null) {
                inRange = day > isoToDay(this.draftStart) && day < isoToDay(this.draftEnd);
            }

            const inPreview = !! this.preview && day >= this.preview[0] && day <= this.preview[1] && ! this.isEndpoint(iso);

            return {
                'adr-day-start': iso === this.draftStart,
                'adr-day-end': iso === this.draftEnd,
                'adr-day-in-range': inRange,
                'adr-day-preview': inPreview,
                'adr-day-today': iso === this.today,
            };
        },

        show(iso) {
            const parts = this.partsOf(iso) || this.partsOf(this.today);

            this.viewYear = parts.y;
            this.viewMonth = parts.m;
        },

        canShift(delta) {
            const target = addMonths(this.viewYear, this.viewMonth, delta);

            return this.years.indexOf(target.y) !== -1 || Math.abs(target.y - this.partsOf(this.today).y) <= 100;
        },

        shift(delta) {
            const target = addMonths(this.viewYear, this.viewMonth, delta);

            this.viewYear = target.y;
            this.viewMonth = target.m;
        },

        toggle() {
            if (this.open) {
                this.cancel();
            } else {
                this.openPanel();
            }
        },

        openPanel() {
            if (this.applying) {
                return;
            }

            // Start from what the page shows; nothing is applied until "apply".
            this.draftStart = this.value.start;
            this.draftEnd = this.value.end;
            this.hover = null;
            this.show(this.draftStart);
            this.open = true;
            this.place();
            this.listen();

            this.$nextTick(() => {
                const target = this.$refs.panel && (this.$refs.panel.querySelector('.adr-day-start') || this.$refs.panel);

                if (target) {
                    target.focus();
                }
            });
        },

        close() {
            this.open = false;
            this.hover = null;
            this.unlisten();
        },

        cancel() {
            if (this.applying) {
                return;
            }

            this.close();
            this.draftStart = this.value.start;
            this.draftEnd = this.value.end;

            this.$nextTick(() => this.$refs.trigger && this.$refs.trigger.focus());
        },

        pick(iso) {
            if (this.applying) {
                return;
            }

            if (this.draftStart === null || this.draftEnd !== null) {
                this.draftStart = iso;
                this.draftEnd = null;

                return;
            }

            const range = normalizeRange(this.draftStart, iso);

            if (range === null) {
                // Longer than MAX_DAYS: start over from this day.
                this.draftStart = iso;
                this.draftEnd = null;

                return;
            }

            this.draftStart = range.start;
            this.draftEnd = range.end;
        },

        choosePreset(preset) {
            if (! isValidRange({ start: preset.start, end: preset.end })) {
                return;
            }

            this.draftStart = preset.start;
            this.draftEnd = preset.end;
            this.show(preset.start);
        },

        clear() {
            this.draftStart = null;
            this.draftEnd = null;
            this.hover = null;
        },

        apply() {
            if (! this.canApply) {
                return;
            }

            const range = this.draftEmpty ? null : { start: this.draftStart, end: this.draftEnd };
            const unchanged = range === null
                ? this.value.is_default
                : ! this.value.is_default && range.start === this.value.start && range.end === this.value.end;

            if (unchanged) {
                this.close();

                return;
            }

            // One navigation per apply; every control stays disabled until the page changes.
            this.applying = true;
            this.$emit('apply', range);
        },

        // Called when the browser restores this page from its back/forward cache.
        reset() {
            this.applying = false;
            this.close();
            this.draftStart = this.value.start;
            this.draftEnd = this.value.end;
        },

        place() {
            const width = Math.min(PANEL_WIDTH, window.innerWidth - 16);

            this.sheet = window.innerWidth < SHEET_BREAKPOINT;

            if (this.sheet || ! this.$refs.trigger) {
                this.panelStyle = {};

                return;
            }

            const rect = this.$refs.trigger.getBoundingClientRect();
            let left = this.rtl ? rect.left : rect.right - width;

            left = Math.max(8, Math.min(left, window.innerWidth - width - 8));

            this.panelStyle = {
                top: Math.round(rect.bottom + 8) + 'px',
                left: Math.round(left) + 'px',
                width: width + 'px',
                maxHeight: Math.max(240, Math.round(window.innerHeight - rect.bottom - 16)) + 'px',
            };
        },

        listen() {
            window.addEventListener('resize', this.place);
            window.addEventListener('scroll', this.place, true);
        },

        unlisten() {
            window.removeEventListener('resize', this.place);
            window.removeEventListener('scroll', this.place, true);
        },
    },
};

function localIsoToday() {
    const now = new Date();

    return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
}

</script>

<style>
/* Scoped by class prefix; the header gives every button a vertical margin, reset it here. */
.adr { position: relative; display: inline-flex; max-width: 100%; }
.adr button, .adr select { margin: 0; font: inherit; }
.adr .adr-trigger {
    display: inline-flex; align-items: center; gap: 0.5rem; min-height: 2.5rem; max-width: 100%;
    padding: 0.375rem 0.75rem; border: 1px solid #e5e7eb; border-radius: 0.5rem; background: #fff;
    color: #424242; font-size: 0.875rem; line-height: 1.25rem; cursor: pointer; white-space: nowrap;
}
.adr .adr-trigger:hover { border-color: #55588b; }
.adr .adr-trigger:focus-visible, .adr-panel button:focus-visible, .adr-panel select:focus-visible, .adr-panel:focus-visible {
    outline: 2px solid #55588b; outline-offset: 2px;
}
.adr .adr-trigger:disabled { opacity: 0.7; cursor: progress; }
.adr-trigger-icon { font-size: 1.25rem; color: #55588b; }
.adr-trigger-text { overflow: hidden; text-overflow: ellipsis; }
.adr-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

.adr-backdrop { position: fixed; inset: 0; z-index: 1040; background: transparent; }
.adr-backdrop-sheet { background: rgba(17, 24, 39, 0.4); }

.adr .adr-panel {
    position: fixed; z-index: 1050; overflow-y: auto; box-sizing: border-box;
    padding: 0.75rem; background: #fff; border: 1px solid #e5e7eb; border-radius: 0.75rem;
    box-shadow: 0 12px 32px rgba(17, 24, 39, 0.18); color: #424242; font-size: 0.875rem; text-align: start;
}
.adr .adr-panel.adr-sheet {
    left: 0; right: 0; bottom: 0; top: auto; width: auto; max-height: 88vh;
    border-radius: 1rem 1rem 0 0; padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));
}

.adr-presets { display: flex; flex-wrap: wrap; gap: 0.375rem; margin-bottom: 0.625rem; }
.adr .adr-chip {
    min-height: 2.25rem; padding: 0.25rem 0.75rem; border: 1px solid #e5e7eb; border-radius: 999px;
    background: #fff; color: #424242; cursor: pointer; font-size: 0.8125rem;
}
.adr .adr-chip:hover { border-color: #55588b; }
.adr .adr-chip-active { background: #55588b; border-color: #55588b; color: #fff; }

.adr-nav { display: flex; align-items: center; gap: 0.375rem; margin-bottom: 0.375rem; }
.adr .adr-nav-button {
    display: inline-flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem; flex: none;
    border: 0; border-radius: 0.5rem; background: transparent; color: #55588b; cursor: pointer;
}
.adr .adr-nav-button:hover { background: #f3f4f6; }
/* Arrows are drawn left/right for LTR; in RTL "back" points right and "forward" points left. */
.adr .adr-arrow { display: block; }
[dir="rtl"] .adr .adr-arrow { transform: scaleX(-1); }
.adr .adr-nav-button:disabled { opacity: 0.35; cursor: default; }
.adr .adr-select {
    flex: 1 1 0; min-width: 0; height: 2.5rem; padding: 0 0.5rem; border: 1px solid #e5e7eb;
    border-radius: 0.5rem; background: #fff; color: #424242; font-size: 0.875rem;
}

.adr-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
.adr-grid th { padding: 0.25rem 0; color: #9ca3af; font-size: 0.75rem; font-weight: 500; text-align: center; }
.adr-grid td { padding: 1px 0; text-align: center; }
.adr .adr-day {
    display: block; width: 100%; height: 2.5rem; border: 0; border-radius: 0.5rem; background: transparent;
    color: #424242; cursor: pointer; font-size: 0.875rem;
}
.adr .adr-day:hover { background: #eef0f7; }
.adr .adr-day-today { box-shadow: inset 0 0 0 1px #55588b; }
.adr .adr-day-in-range, .adr .adr-day-preview { background: #e8e9f3; border-radius: 0; }
.adr .adr-day-preview { background: #f1f2f8; }
.adr .adr-day-start, .adr .adr-day-end { background: #55588b; color: #fff; }
.adr .adr-day:disabled { cursor: progress; }

.adr-status { min-height: 2.5rem; margin: 0.5rem 0; color: #4b5563; font-size: 0.8125rem; line-height: 1.25rem; }
.adr-actions { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
.adr-spacer { flex: 1 1 auto; }
.adr .adr-button { min-height: 2.5rem; padding: 0 1rem; border-radius: 0.5rem; cursor: pointer; font-size: 0.875rem; font-weight: 500; }
.adr .adr-button-ghost { border: 1px solid transparent; background: transparent; color: #55588b; }
.adr .adr-button-ghost:hover { background: #f3f4f6; }
.adr .adr-button-primary { border: 1px solid #55588b; background: #55588b; color: #fff; }
.adr .adr-button:disabled { opacity: 0.45; cursor: default; }
</style>
