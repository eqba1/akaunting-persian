/**
 * First we will load all of this project's JavaScript dependencies which
 * includes Vue and other libraries. It is a great starting point when
 * building robust, powerful web applications using Vue and Laravel.
 */

require('./../../bootstrap');

import Vue from 'vue';

import DashboardPlugin from './../../plugins/dashboard-plugin';
import BulkAction from './../../plugins/bulk-action';

import Global from './../../mixins/global';
import Form from './../../plugins/form';
import CardForm from './../../components/CreditCard/CardForm';
import Swiper, { Navigation, Pagination } from 'swiper';

Swiper.use([Navigation, Pagination]);

// plugin setup
Vue.use(DashboardPlugin);

const app = new Vue({
    el: '#app',

    mixins: [
        Global
    ],

    components: {
        CardForm
    },

    data: function() {
        return {
            form:  new Form('portal'),
            bulk_action: new BulkAction('portal'),

            // for profile
            show_password: false,

            // for payments
            connect: {
                show: false,
                currency: {},
                documents: [],
            },

            // for invoices
            redirectForm: new Form('redirect-form'),
            method_show_html: '',
            // The method the customer picked on a tab, and the id of the latest request for a payment card.
            payment_method_chosen: null,
            payment_method_request: 0,
            formData: {
                cardName: '',
                cardNumber: '',
                cardMonth: '',
                cardYear: '',
                cardCvv: '',
                storeCard: false,
                card_id: 0,
            },
        }
    },

    mounted() {
        if (typeof this.form.password !== 'undefined') {
            this.form.password = '';
        }

        new Swiper(".swiper-links", {
            loop: false,
            slidesPerView: 3,
            pagination: {
                el: ".swiper-pagination",
                clickable: true
            },
            navigation: {
                nextEl: ".swiper-button-next",
                prevEl: ".swiper-button-prev",
            },
        });
    },

    methods: {
        // for profile
        onChangePassword(event) {
            if (this.show_password == false) {
                event.target.closest('.grid-rows-4').classList.replace('grid-rows-4', 'grid-rows-5');
                event.target.closest('.grid-rows-5').nextElementSibling.classList.replace('grid-rows-4', 'grid-rows-5');

                this.show_password = true;
            } else {
                event.target.closest('.grid-rows-5').classList.replace('grid-rows-5', 'grid-rows-4');
                event.target.closest('.grid-rows-4').nextElementSibling.classList.replace('grid-rows-5', 'grid-rows-4');

                this.show_password = false;
            }
        },

        // for payments
        onConnect(transaction, currency, documents) {
            this.connect.show = true;

            this.connect.transaction = transaction;

            this.connect.currency = {
                decimal_mark: currency.decimal_mark,
                precision: currency.precision,
                symbol: currency.symbol,
                symbol_first: currency.symbol_first,
                thousands_separator: currency.thousands_separator,
            };

            this.connect.documents = documents;
        },

        // for invoices
        onChangePaymentMethod(payment_method, chosen = false) {
            if (! payment_method) {
                return;
            }

            // The hidden method select re-emits its default after mounting; it must not replace a tab the customer chose.
            if (chosen) {
                this.payment_method_chosen = payment_method;
            } else if (this.payment_method_chosen && this.payment_method_chosen !== payment_method) {
                return;
            }

            const request_id = ++this.payment_method_request;

            let method = payment_method.split('.');

            let path = url + '/portal/' + method[0] + '/invoices/' + this.form.document_id;

            this.method_show_html = Vue.component('payment-method-confirm', function (resolve, reject) {
                resolve({
                    template:'<div id="loading" class="description text-center"><i class="submit-spin absolute w-2 h-2 rounded-full left-0 right-0 -top-3.5 m-auto"></i></div>'
                })
            });

            axios.get(path, {
                params: {
                    payment_method: payment_method
                }
            })
            .then(response => {
                // A response for an earlier choice must not overwrite the current card.
                if (request_id !== this.payment_method_request) {
                    return;
                }

                this.method_show_html = '';

                if (response.data.redirect) {
                    location = response.data.redirect;
                }

                if (response.data.html) {
                    this.method_show_html = Vue.component('payment-method-confirm', function (resolve, reject) {
                          resolve({
                            template: '<div>' + response.data.html + '</div>',

                            mixins: [
                                Global
                            ],

                            components: {
                                CardForm
                            },

                            created: function() {
                                this.form = new Form('redirect-form');
                            },

                            mounted: function() {
                                let form = this.$el.querySelector('form');

                                this.form = new Form(form ? form.id : 'redirect-form');
                            },

                            data: function () {
                                return {
                                    form: {},
                                    formData: {
                                        cardName: '',
                                        cardNumber: '',
                                        cardMonth: '',
                                        cardYear: '',
                                        cardCvv: '',
                                        storeCard: false,
                                        card_id: 0,
                                    }
                                }
                            },

                            methods: {
                                onRedirectConfirm() {
                                    if (this.form.loading) {
                                        return;
                                    }

                                    this.form.loading = true;

                                    this.$emit('interface', this.form);
                                }
                            }
                          })
                    });
                }
            })
            .catch(error => {
                if (request_id !== this.payment_method_request) {
                    return;
                }

                this.showPaymentMethodError(error);
            });
        },

        onRedirectConfirm(form) {
            this.redirectForm = (form instanceof Form) ? form : new Form('redirect-form');

            axios.post(this.redirectForm.action, this.redirectForm.data())
            .then(response => {
                if (response.data.redirect) {
                    location = response.data.redirect;
                }

                if (response.data.success) {
                    location.reload();
                }

                if (! response.data.redirect && ! response.data.success) {
                    this.redirectForm.loading = false;
                }
            })
            .catch(error => {
                this.redirectForm.loading = false;

                this.showPaymentMethodError(error);
            });
        },

        // Renders a request failure as text. The message used to be assigned as a component
        // name, which threw InvalidCharacterError and left the customer with no feedback.
        showPaymentMethodError(error) {
            let message = (error && error.response && error.response.data && typeof error.response.data.message === 'string' && error.response.data.message)
                || (error && error.message)
                || '';

            this.method_show_html = Vue.component('payment-method-error', function (resolve) {
                resolve({
                    template: '<div role="alert" class="text-sm text-red-700 py-2">{{ message }}</div>',
                    data: function () {
                        return { message: message };
                    },
                });
            });
        },

        onChangePaymentMethodSigned(payment_method, chosen = false) {
            if (! payment_method) {
                return;
            }

            // The hidden method select re-emits its default after mounting; it must not replace a tab the customer chose.
            if (chosen) {
                this.payment_method_chosen = payment_method;
            } else if (this.payment_method_chosen && this.payment_method_chosen !== payment_method) {
                return;
            }

            const request_id = ++this.payment_method_request;

            this.form.payment_action = payment_method;

            let method = payment_method.split('.');

            let payment_action = payment_action_path[method[0]];

            this.method_show_html = Vue.component('payment-method-confirm', function (resolve, reject) {
                resolve({
                    template:'<div id="loading" class="description text-center"><i class="submit-spin absolute w-2 h-2 rounded-full left-0 right-0 -top-3.5 m-auto"></i></div>'
                })
            });

            axios.get(payment_action, {
                params: {
                    payment_method: payment_method
                }
            })
            .then(response => {
                // A response for an earlier choice must not overwrite the current card.
                if (request_id !== this.payment_method_request) {
                    return;
                }

                this.method_show_html = '';

                if (response.data.redirect) {
                    location = response.data.redirect;
                }

                if (response.data.html) {
                    this.method_show_html = Vue.component('payment-method-confirm', function (resolve, reject) {
                          resolve({
                            template: '<div>' + response.data.html + '</div>',

                            mixins: [
                                Global
                            ],

                            components: {
                                CardForm
                            },

                            created: function() {
                                this.form = new Form('redirect-form');
                            },

                            mounted: function() {
                                let form = this.$el.querySelector('form');

                                this.form = new Form(form ? form.id : 'redirect-form');
                            },

                            data: function () {
                                return {
                                    form: {},
                                    formData: {
                                        cardName: '',
                                        cardNumber: '',
                                        cardMonth: '',
                                        cardYear: '',
                                        cardCvv: '',
                                        storeCard: false,
                                        card_id: 0,
                                    }
                                }
                            },

                            methods: {
                                onRedirectConfirm() {
                                    if (this.form.loading) {
                                        return;
                                    }

                                    this.form.loading = true;

                                    this.$emit('interface', this.form);
                                }
                            }
                          })
                    });
                }
            })
            .catch(error => {
                if (request_id !== this.payment_method_request) {
                    return;
                }

                this.showPaymentMethodError(error);
            });
        },
    },
});
