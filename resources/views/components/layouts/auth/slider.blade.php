@stack('slider_start')
@if (\App\Utilities\Ashkra::active())
<aside class="as-auth-side">
    <div class="as-brand-mark"><img src="{{ asset('public/img/akaunting-logo-white.svg') }}" class="as-brand-logo" alt="Akaunting" /><strong>Akaunting</strong></div>
    <h2>حساب و کتاب کسب‌وکار، روشن و مرتب</h2>
    <ul>
        <li>{{ \App\Utilities\Ashkra::icon('receipt-text', 20) }} {{ trans('auth.information.invoice') }}</li>
        <li>{{ \App\Utilities\Ashkra::icon('chart-pie', 20) }} {{ trans('auth.information.reports') }}</li>
        <li>{{ \App\Utilities\Ashkra::icon('wallet', 20) }} {{ trans('auth.information.expense') }}</li>
        <li>{{ \App\Utilities\Ashkra::icon('calendar-clock', 20) }} تقویم سررسیدها و یادآور پیامکی</li>
    </ul>
</aside>
@else
<div class="hidden lg:block md:w-6/12 h-full flex-col h-fit">
    <div class="swiper bg-cover bg-bottom bg-no-repeat h-screen py-24">
        <div class="swiper-container h-full -mt-12">
            <div class="swiper-wrapper">
                <div class="swiper-slide flex justify-center flex-col items-center">
                    <div style="width:450px; height:450px;">
                        <img src="{{ asset('public/img/auth/folder.png') }}" alt="{{ trans('auth.information.invoice') }}" />
                    </div>

                    <h1 class="text-3xl text-black-400 font-bold">
                        {{ trans('auth.information.invoice') }}
                    </h1>
                </div>

                <div class="swiper-slide flex justify-center flex-col items-center">
                    <div style="width:450px; height:450px;">
                        <img src="{{ asset('public/img/auth/chart.png') }}" alt="{{ trans('auth.information.reports') }}" />
                    </div>

                    <h1 class="text-3xl text-black-400 font-bold">
                        {{ trans('auth.information.reports') }}
                    </h1>
                </div>

                <div class="swiper-slide flex justify-center flex-col items-center">
                    <div style="width:450px; height:450px;">
                        <img src="{{ asset('public/img/auth/client.png') }}" alt="{{ trans('auth.information.expense') }}" />
                    </div>

                    <h1 class="text-3xl text-black-400 font-bold">
                        {{ trans('auth.information.expense') }}
                    </h1>
                </div>

                <div class="swiper-slide flex justify-center flex-col items-center">
                    <div style="width:450px; height:450px;">
                        <img src="{{ asset('public/img/auth/layout.png') }}" alt="{{ trans('general.dashboard') }}" />
                    </div>

                    <h1 class="text-3xl text-black-400 font-bold">
                        {{ trans('auth.information.customize') }}
                    </h1>
                </div>
            </div>

            <div class="swiper-pagination w-full flex justify-center pb-12 gap-1"></div>
        </div>
    </div>
</div>
@endif
@stack('slider_end')
