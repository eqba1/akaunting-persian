/**
 * First we will load all of this project's JavaScript dependencies which
 * includes Vue and other libraries. It is a great starting point when
 * building robust, powerful web applications using Vue and Laravel.
 */

require('./../../bootstrap');

import Vue from 'vue';

import DashboardPlugin from './../../plugins/dashboard-plugin';

import Global from './../../mixins/global';

import Form from './../../plugins/form';
import BulkAction from './../../plugins/bulk-action';

// plugin setup
Vue.use(DashboardPlugin);

const app = new Vue({
    el: '#app',

    mixins: [
        Global
    ],

    data: function () {
        return {
            form: new Form('postal-label'),
            bulk_action: new BulkAction('postal-labels'),
            manual_receiver: false,
        }
    },

    methods: {
        // Shows the receiver fields; hiding them again clears them so no half-typed receiver is saved.
        onToggleManualReceiver() {
            this.manual_receiver = ! this.manual_receiver;

            if (! this.manual_receiver) {
                ['receiver_name', 'receiver_phone', 'receiver_state', 'receiver_city', 'receiver_zip_code', 'receiver_address'].forEach((field) => {
                    this.form[field] = '';
                    this.form.errors.clear(field);
                });
            }
        },
    },
});
