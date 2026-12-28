<template>
    <base-input :label="title"
        :name="name"
        :class="[
            {'readonly': readonly},
            {'disabled': disabled},
            {'hidden-year': hiddenYear},
            {'data-value-min': dataValueMin},
            formClasses
        ]"
        :footer-error="formError"
        :appendIcon="icon"
        :readonly="readonly"
        :disabled="disabled"
        :not-required="notRequired"
        @focus="focus"
        >
        <persian-date-picker v-if="isJalali" slot-scope="{focus, blur}"
            :name="dataName"
            v-model="jalaliModel"
            :format="jalaliValueFormat"
            :display-format="displayFormat"
            :convert-numbers="persianDigits"
            :min="dateConfig.minDate || undefined"
            :max="dateConfig.maxDate || undefined"
            :clearable="notRequired"
            :disabled="disabled"
            :readonly="readonly"
            :placeholder="placeholder"
            input-class="datepicker w-full text-sm px-3 py-2.5 mt-1 rounded-lg border border-light-gray text-black placeholder-light-gray bg-white disabled:bg-gray-200 focus:outline-none focus:ring-transparent focus:border-purple"
            @open="focus"
            @close="blur"
            @change="change">
        </persian-date-picker>

        <flat-picker v-else slot-scope="{focus, blur}"
            :name="dataName"
            @on-open="focus"
            @on-close="blur"
            :config="dateConfig"
            class="datepicker w-full text-sm px-3 py-2.5 mt-1 rounded-lg border border-light-gray text-black placeholder-light-gray bg-white disabled:bg-gray-200 focus:outline-none focus:ring-transparent focus:border-purple"
            v-model="real_model"
            :placeholder="placeholder"
            @input="change"
            :readonly="readonly"
            :disabled="disabled">
        </flat-picker>
    </base-input>
</template>

<script>
import flatPicker from "vue-flatpickr-component";
import "flatpickr/dist/flatpickr.css";
import PersianDatePicker from "vue-persian-datetime-picker";

export default {
    name: 'akaunting-date',

    components: {
        flatPicker,
        'persian-date-picker': PersianDatePicker
    },

    props: {
        title: {
            type: String,
            default: '',
            description: "Modal header title"
        },

        dataName: {
            type: String,
            default: '',
            description: "Modal header title"
        },

        placeholder: {
            type: String,
            default: '',
            description: "Modal header title"
        },

        readonly: {
            type: Boolean,
            default: false,
            description: "Input readonly status"
        },

        notRequired: {
            type: Boolean,
            default: false
        },

        period: {
            type: [Number, String],
            default: "0",
            description: "Payment period"
        },

        disabled: {
            type: Boolean,
            default: false,
            description: "Input disabled status"
        },

        formClasses: null,

        formError: null,

        name: null,

        value: {
            default: null,
            description: "Input value defalut"
        },

        model: {
            default: null,
            description: "Input model defalut"
        },

        dateConfig: {
            type: Object,
            default: function () {
                return {
                    allowInput: true,
                    altFormat: "d M Y",
                    altInput: true,
                    dateFormat: "Y-m-d",
                    wrap: true,
                };
            },
            description: "FlatPckr date configuration"
        },

        icon: {
            type: String,
            description: "Prepend icon (left)"
        },

        locale: {
            type: String,
            default: 'en',
        },

        hiddenYear: {
            type: [Boolean, String]
        },

        dataValueMin: {
            type: [Boolean, String, Date]
        }
    },

    data() {
        return {
            real_model: '',
        }
    },

    computed: {
        // The active calendar is published by the Blade layout on window.Laravel.
        isJalali() {
            return !!(window.Laravel && window.Laravel.calendar === 'jalali');
        },

        // Some fields (financial year start) store a day-month pair with no year.
        // Those are Jalali day-months, so both the value and the display keep the
        // j-prefixed tokens; everything else stores a Gregorian ISO date.
        isDayMonthOnly() {
            let format = (this.dateConfig && this.dateConfig.dateFormat) || '';

            return format !== '' && format.indexOf('Y') === -1 && format.indexOf('y') === -1;
        },

        jalaliValueFormat() {
            return this.isDayMonthOnly ? 'jYYYY/jMM/jDD' : 'YYYY-MM-DD';
        },

        // Fields like the financial year start store a bare "DD-MM" with no year.
        // Parsed as-is that is Jalali year 0, so the calendar popup would open
        // more than a millennium in the past. Pin the current Jalali year on the
        // way in and strip it again on the way out, leaving what the server
        // stores untouched.
        jalaliModel: {
            get() {
                if (! this.isDayMonthOnly) {
                    return this.real_model;
                }

                let parts = String(this.real_model || '').split('-');

                if (parts.length !== 2 || ! this.currentJalaliYear) {
                    return '';
                }

                return this.currentJalaliYear + '/' + parts[1] + '/' + parts[0];
            },

            set(value) {
                if (! this.isDayMonthOnly) {
                    this.real_model = value;

                    return;
                }

                let parts = String(value || '').split('/');

                this.real_model = parts.length === 3 ? parts[2] + '-' + parts[1] : '';
            },
        },

        currentJalaliYear() {
            return (window.Laravel && window.Laravel.jalaliYear) || null;
        },

        // Value stays Gregorian (YYYY-MM-DD); only the visible text is Jalali.
        //
        // Tokens here are moment-jalaali's, NOT flatpickr's. They look similar
        // but are not interchangeable: flatpickr's `F` (full month name) has no
        // j-prefixed counterpart, and moment-jalaali silently emits an unknown
        // token verbatim rather than failing -- `jF` rendered as the literal
        // text "jF". The full month name is `jMMMM`.
        displayFormat() {
            return this.isDayMonthOnly ? 'jD jMMMM' : 'jYYYY/jMM/jDD';
        },

        // Persian digits are display-only; the emitted value keeps Latin digits.
        persianDigits() {
            return !!(window.Laravel && window.Laravel.persianDigits);
        },
    },

    created() {
        if (this.locale !== 'en') {
            try {
                const lang = require(`flatpickr/dist/l10n/${this.locale}.js`).default[this.locale];

                this.dateConfig.locale = lang;
            }
            catch (e) {
            }
        }
    },

    mounted() {
        this.real_model = this.value;

        if (this.model) {
            this.real_model = this.model;
        }

        this.$emit('interface', this.real_model);
    },

    methods: {
        change() {
            this.$emit('interface', this.real_model);

            this.$emit('change', this.real_model);
        },

        focus() {
            let date_wrapper_html = document.querySelectorAll('.numInputWrapper');

            if (this.hiddenYear) {
                date_wrapper_html.forEach((wrapper) => {
                    wrapper.classList.add('hidden-year-flatpickr');
                });
            } else {
                date_wrapper_html.forEach((wrapper) => {
                    wrapper.classList.remove('hidden-year-flatpickr');
                });
            }
        },

        addDays(dateInput) {
            if (!this.period) {
                return;
            }

            let dateString = new Date(dateInput);
            let aMillisec = 86400000;
            let dateInMillisecs = dateString.getTime();
            let settingPaymentTermInMs = parseInt(this.period) * aMillisec;
            let prospectedDueDate = new Date(dateInMillisecs + settingPaymentTermInMs);

            return prospectedDueDate;
        },
    },

    watch: {
        value: function(val) {
            this.real_model = val;
        },

        dateConfig: function() {
           if (!this.dateConfig.minDate) {
               return;
           }

            if (this.real_model < this.dateConfig.minDate) {
                this.real_model = this.addDays(this.dateConfig.minDate);
            }
        },
    }
}
</script>

<style>
    .hidden-year-flatpickr {
        display: none !important;
    }
</style>
