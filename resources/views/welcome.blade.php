@extends('layouts.app')

@section('content')
<style nonce="{{ $cspNonce }}">
    nav.fixed.bottom-0 { display: none !important; }
    details.ob-faq > summary { list-style: none; }
    details.ob-faq > summary::-webkit-details-marker { display: none; }
    .ob-faq-chevron { display: inline-block; transition: transform 0.2s ease; }
    details.ob-faq[open] .ob-faq-chevron { transform: rotate(180deg); }
    .ob-badge-live { background-color: rgba(255, 255, 255, 0.2); }
    .ob-grad-preview { background: linear-gradient(90deg, #10b981, #2dd4bf); }
</style>

@php
    $appName = \App\Models\Setting::get('app_name', __('messages.app_name'));
    $canRegister = \App\Models\Setting::get('enable_registration', '1') == '1';
    $isBn = app()->getLocale() === 'bn';

    $trustCards = $isBn ? [
        ['stat' => '১০+', 'title' => 'দৈনিক ট্র্যাকার', 'sub' => 'খাবার, পানি, ঘুম, ওজন ও ব্যায়াম'],
        ['stat' => '৫ বেলা', 'title' => 'বাংলাদেশি মিল প্ল্যান', 'sub' => 'ভাত, মুরগি, গরু, চা ও স্ন্যাকস'],
        ['stat' => 'PWA', 'title' => 'মোবাইল অ্যাপ অভিজ্ঞতা', 'sub' => 'অফলাইন ক্যাশ ও পুশ রিমাইন্ডার'],
        ['stat' => '১০০%', 'title' => 'প্রাইভেট ও সুরক্ষিত', 'sub' => 'আলাদা ইউজার ডেটা ও ডার্ক মোড'],
    ] : [
        ['stat' => '10+', 'title' => 'Daily Trackers', 'sub' => 'Meals, hydration, sleep, weight & habits'],
        ['stat' => '5 Slots', 'title' => 'Bangladeshi Meals', 'sub' => 'Rice, chicken, beef, tea & quick snacks'],
        ['stat' => 'PWA', 'title' => 'Installable App', 'sub' => 'Offline support & web push reminders'],
        ['stat' => '100%', 'title' => 'Private & Isolated', 'sub' => 'Strict tenant isolation & dark mode'],
    ];

    $features = $isBn ? [
        ['icon' => '🍛', 'title' => '৫-বেলার মিল ও স্ন্যাকস', 'desc' => 'সকাল, দুপুর, সন্ধ্যা, রাত ও স্ন্যাকস লগ করুন; ভাত, মুরগি, গরুর মাংস, চা আগে থেকেই সেট করা।'],
        ['icon' => '🥚', 'title' => 'অত্যাবশ্যকীয় আইটেম ও স্টক', 'desc' => 'ডিম, কলা, খেজুর বা প্রতিদিনের ওষুধ/সাপ্লিমেন্টের স্টক কমলেই স্বয়ংক্রিয় অ্যালার্ট পান।'],
        ['icon' => '💧', 'title' => 'স্মার্ট পানি রিমাইন্ডার', 'desc' => 'দৈনিক পানির গ্লাস হিসেব রাখুন; ঘুমের সময়ে নীরব থাকার অপশনসহ।'],
        ['icon' => '🕌', 'title' => 'নামাজ, ঘুম ও মুড জার্নাল', 'desc' => '৫ ওয়াক্ত নামাজ, ঘুমের সময় (শোয়া ও ওঠা থেকে অটো হিসেব) এবং দৈনিক মুড নোট রাখুন।'],
        ['icon' => '🏃', 'title' => 'ব্যায়াম ও ক্যালরি এস্টিমেটর', 'desc' => 'হাঁটা, দৌড় বা ওয়ার্কআউট লগ করলে শরীরের ওজন অনুযায়ী আনুমানিক ক্যালরি বার্ন হিসেব হয়।'],
        ['icon' => '🎯', 'title' => 'ব্যক্তিগত লক্ষ্য ও প্রোগ্রেস', 'desc' => 'ক্যালরি, প্রোটিন, পানি, ঘুম ও সাপ্তাহিক ব্যায়ামের লক্ষ্য ঠিক করে অগ্রগতি দেখুন।'],
        ['icon' => '📊', 'title' => 'অ্যানালিটিক্স, CSV ও PDF', 'desc' => 'সাপ্তাহিক/মাসিক চার্ট দেখুন এবং এক ক্লিকে CSV বা PDF হেলথ রিপোর্ট ডাউনলোড করুন।'],
        ['icon' => '🌐', 'title' => 'বাংলা ও ইংরেজি সাপোর্ট', 'desc' => 'যে কোনো সময় উপরের মেনু থেকে বাংলা/ইংরেজি ভাষা ও লাইট/ডার্ক থিম পরিবর্তন করুন।'],
    ] : [
        ['icon' => '🍛', 'title' => '5-Slot Meal & Snack Log', 'desc' => 'Log Breakfast, Lunch, Evening, Dinner & Snacks with Bangladeshi staples preloaded for you.'],
        ['icon' => '🥚', 'title' => 'Essentials & Low-Stock Alerts', 'desc' => 'Track daily staples (eggs, bananas, dates) & supplements with automated low-stock alerts.'],
        ['icon' => '💧', 'title' => 'Smart Water Reminders', 'desc' => 'Track hydration against your daily glass target with quiet bedtime hours built in.'],
        ['icon' => '🕌', 'title' => 'Prayer, Sleep & Mood', 'desc' => 'Check off 5 daily prayers, derive sleep duration from bed/wake times, and keep a journal.'],
        ['icon' => '🏃', 'title' => 'Workouts & Burn Estimator', 'desc' => 'Log custom or quick workouts with automatic calorie-burn estimation based on your weight.'],
        ['icon' => '🎯', 'title' => 'Personal Goals & Targets', 'desc' => 'Set daily targets for calories, protein, water, sleep, prayers, and active minutes.'],
        ['icon' => '📊', 'title' => 'Analytics, CSV & PDF', 'desc' => 'Visualize nutrition and habit streaks, then export full reports as CSV or clean PDF files.'],
        ['icon' => '🌐', 'title' => 'Bilingual EN / BN & Dark Mode', 'desc' => 'Switch instantly between English and বাংলা from the top bar alongside light or dark mode.'],
    ];

    $mealSlots = $isBn ? [
        ['slot' => 'সকাল', 'items' => 'ভাত / রুটি · ডিম · চা', 'cal' => '৪২০ ক্যাল'],
        ['slot' => 'দুপুর', 'items' => 'ভাত · মুরগির মাংস · সবজি', 'cal' => '৬৮০ ক্যাল'],
        ['slot' => 'রাত', 'items' => 'গরুর মাংস / মাছ · সালাদ', 'cal' => '৫৫০ ক্যাল'],
        ['slot' => 'দৈনিক আইটেম', 'items' => 'কলা · খেজুর · পানি ৮ গ্লাস', 'cal' => '২০০ ক্যাল'],
    ] : [
        ['slot' => 'Breakfast', 'items' => 'Rice / Ruti · Eggs · Tea', 'cal' => '420 kcal'],
        ['slot' => 'Lunch', 'items' => 'Steamed Rice · Chicken Curry · Veg', 'cal' => '680 kcal'],
        ['slot' => 'Dinner', 'items' => 'Beef / Fish · Light Salad', 'cal' => '550 kcal'],
        ['slot' => 'Daily Staples', 'items' => 'Banana · Dates · Water 8 glasses', 'cal' => '200 kcal'],
    ];

    $steps = $isBn ? [
        ['n' => '1', 'title' => 'মিনিটেই অ্যাকাউন্ট তৈরি করুন', 'desc' => 'সাইন-আপ করার সাথে সাথেই নিয়মিত বাংলাদেশি খাবার ও দৈনিক অ্যাক্টিভিটি প্রিসেট হিসেবে যুক্ত হয়ে যায়।'],
        ['n' => '2', 'title' => 'প্রতিদিনের রুটিন এক ট্যাপে লগ করুন', 'desc' => 'খাবারের পরিমাণ বা ক্যালরি দেওয়া সম্পূর্ণ ঐচ্ছিক—চাইলে শুধু নাম সিলেক্ট করেই মিল সেভ করতে পারবেন।'],
        ['n' => '3', 'title' => 'রিপোর্ট দেখুন ও রিমাইন্ডারে থাকুন', 'desc' => 'ড্যাশবোর্ডে সারাদিনের ভারসাম্য দেখুন, লক্ষ্য পূরণ করুন এবং প্রয়োজন হলে CSV/PDF এক্সপোর্ট নিন।'],
    ] : [
        ['n' => '1', 'title' => 'Create your account', 'desc' => 'Sign up in seconds — starter Bangladeshi foods, daily staples, and quick workouts are seeded automatically.'],
        ['n' => '2', 'title' => 'Log your day in seconds', 'desc' => 'Quantity and calories are 100% optional — record meals fast or include full macro details when you want.'],
        ['n' => '3', 'title' => 'Track trends & hit goals', 'desc' => 'Review balanced daily progress cards, receive timely reminders, and export CSV/PDF summaries anytime.'],
    ];

    $faqs = $isBn ? [
        ['q' => 'প্রতিবার খাবারের ওজন বা ক্যালরি দেওয়া কি বাধ্যতামূলক?', 'a' => 'একদমই না। পরিমাণ, ক্যালরি ও ম্যাক্রো সম্পূর্ণ ঐচ্ছিক। আপনার সেভ করা খাবারে ক্যালরি দেওয়া থাকলে তা স্বয়ংক্রিয়ভাবে দৈনিক কার্ডে যোগ হবে।'],
        ['q' => 'বাংলাদেশি রেগুলার খাবার কি আলাদা করে বানাতে হবে?', 'a' => 'না—অ্যাকাউন্ট খোলার পরই ভাত, মুরগির মাংস, গরুর মাংস, দুধ চা / রঙ চা সহ রেগুলার খাবার ও দৈনিক অত্যাবশ্যকীয় আইটেম (ডিম, কলা, খেজুর) যুক্ত থাকে।'],
        ['q' => 'ফোনে মোবাইল অ্যাপের মতো ব্যবহার করা যাবে?', 'a' => 'হ্যাঁ, এটি একটি পূর্ণাঙ্গ Installable PWA। ব্রাউজার থেকে Install App চেপে হোম স্ক্রিনে যোগ করতে ও পুশ নোটিফিকেশন চালু করতে পারবেন।'],
        ['q' => 'আমার ব্যক্তিগত স্বাস্থ্য তথ্য কি নিরাপদ?', 'a' => 'হ্যাঁ, প্রতিটি ব্যবহারকারীর খাবার, স্টক, ওজন, জার্নাল ও অ্যানালিটিক্স সম্পূর্ণ আলাদা এবং নিরাপত্তা স্তরে সুরক্ষিত থাকে।'],
    ] : [
        ['q' => 'Do I have to weigh food or enter calories every time?', 'a' => 'Not at all. Portion sizes, calories, and macros are completely optional. When your saved foods include macro values, they automatically roll up into your daily summary cards.'],
        ['q' => 'Are everyday Bangladeshi foods included out of the box?', 'a' => 'Yes — new accounts start preloaded with common staples like rice, chicken, beef, tea, and everyday checklist items such as eggs, bananas, and dates.'],
        ['q' => 'Can I install OmniBalance like a mobile app?', 'a' => 'Yes. OmniBalance is an installable Progressive Web App (PWA) supporting offline resilience, dark mode, and optional Web Push reminders for water and items.'],
        ['q' => 'Is my health and habit data private?', 'a' => 'Yes. Every account has strict tenant data isolation, secure session protections, and self-service JSON data export or account deletion from Profile.'],
    ];
@endphp

<div class="px-5 pt-6 pb-12">

    {{-- Hero --}}
    <div class="text-center">
        <div class="inline-flex w-20 h-20 bg-gradient-to-br from-emerald-400 to-emerald-600 rounded-3xl items-center justify-center mb-5 shadow-lg shadow-emerald-500/30">
            <span class="text-4xl">🌱</span>
        </div>

        <h1 class="text-3xl font-extrabold text-gray-900 dark:text-white leading-tight">
            {{ $appName }}
        </h1>
        <p class="mt-1 text-base font-semibold text-primary">
            {{ $isBn ? 'আপনার সম্পূর্ণ দৈনন্দিন স্বাস্থ্য ও অভ্যাসের সঙ্গী' : 'Your Holistic Daily Wellness Hub' }}
        </p>

        <p class="mt-4 text-gray-500 dark:text-gray-400 text-[15px] leading-relaxed max-w-sm mx-auto">
            {{ $isBn
                ? '৫ বেলার খাবার, অত্যাবশ্যকীয় আইটেম, পানি, ওজন, ঘুম, নামাজ, ব্যায়াম এবং ব্যক্তিগত লক্ষ্য—সবকিছুই এখন এক শান্ত ও সুন্দর অ্যাপে।'
                : 'Track your 5 daily meals, essential items, hydration, weight, sleep, prayers, workouts, and personal goals — all in one calm, fast workspace.' }}
        </p>

        <div class="mt-7 space-y-3">
            @if($canRegister)
                <a href="{{ route('register') }}"
                   class="block w-full bg-primary hover:bg-emerald-600 text-white font-bold py-4 rounded-2xl transition-all shadow-lg shadow-emerald-500/30 hover:shadow-xl transform hover:-translate-y-0.5">
                    {{ $isBn ? 'শুরু করুন — সম্পূর্ণ ফ্রি' : "Get Started — it's free" }}
                </a>
            @endif
            <a href="{{ route('login') }}"
               class="block w-full bg-white dark:bg-gray-800 text-gray-800 dark:text-white border-2 border-gray-200 dark:border-gray-700 hover:border-primary dark:hover:border-primary font-bold py-3 rounded-2xl transition-all">
                {{ __('messages.login') }}
            </a>
        </div>
    </div>

    {{-- Trust & capability highlights (4 cards) --}}
    <div class="mt-8 grid grid-cols-2 gap-3 text-center">
        @foreach($trustCards as $card)
            <div class="bg-white dark:bg-gray-800 rounded-2xl p-3 border border-gray-100 dark:border-gray-700 shadow-sm">
                <p class="text-xl font-extrabold text-primary">{{ $card['stat'] }}</p>
                <p class="text-xs font-bold text-gray-800 dark:text-gray-100 mt-0.5">{{ $card['title'] }}</p>
                <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5 leading-snug">{{ $card['sub'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Interactive-style Live Daily Snapshot Preview --}}
    <section class="mt-10 bg-white dark:bg-gray-800 rounded-3xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="ob-grad-preview p-4 text-white flex items-center justify-between gap-2">
            <div>
                <div class="text-[11px] font-bold uppercase opacity-90">
                    {{ $isBn ? 'এক নজরে দৈনিক ড্যাশবোর্ড প্রিভিউ' : 'Sample Daily Balance View' }}
                </div>
                <div class="text-lg font-extrabold mt-0.5">
                    {{ $isBn ? 'আজকের সারাংশ ও মিল ট্র্যাকার' : 'Today’s Nutrition & Habits' }}
                </div>
            </div>
            <span class="ob-badge-live px-3 py-1 rounded-xl text-[11px] font-bold">
                {{ $isBn ? 'সর্বদা প্রস্তুত' : 'Live Sync' }}
            </span>
        </div>

        <div class="p-4 space-y-4">
            {{-- Macro Snapshot Bar --}}
            <div class="grid grid-cols-4 gap-2 text-center">
                <div class="rounded-xl bg-emerald-50 dark:bg-emerald-900/20 p-2">
                    <div class="text-[10px] font-bold text-gray-500 dark:text-gray-400">{{ $isBn ? 'ক্যালরি' : 'Calories' }}</div>
                    <div class="text-sm font-extrabold text-emerald-700 dark:text-emerald-300">1,850</div>
                </div>
                <div class="rounded-xl bg-blue-50 dark:bg-blue-900/20 p-2">
                    <div class="text-[10px] font-bold text-gray-500 dark:text-gray-400">{{ $isBn ? 'প্রোটিন' : 'Protein' }}</div>
                    <div class="text-sm font-extrabold text-blue-700 dark:text-blue-300">78g</div>
                </div>
                <div class="rounded-xl bg-amber-50 dark:bg-amber-900/20 p-2">
                    <div class="text-[10px] font-bold text-gray-500 dark:text-gray-400">{{ $isBn ? 'কার্বস' : 'Carbs' }}</div>
                    <div class="text-sm font-extrabold text-amber-700 dark:text-amber-300">215g</div>
                </div>
                <div class="rounded-xl bg-purple-100 dark:bg-gray-900/30 p-2">
                    <div class="text-[10px] font-bold text-gray-500 dark:text-gray-400">{{ $isBn ? 'ফ্যাট' : 'Fats' }}</div>
                    <div class="text-sm font-extrabold text-purple-500">54g</div>
                </div>
            </div>

            {{-- Sample Meal Slots --}}
            <div class="space-y-2">
                @foreach($mealSlots as $slot)
                    <div class="flex items-center justify-between gap-2 rounded-xl bg-gray-50 dark:bg-gray-900/40 px-3 py-2 border border-gray-100 dark:border-gray-700 text-xs">
                        <div class="min-w-0">
                            <span class="font-extrabold text-gray-800 dark:text-gray-100">{{ $slot['slot'] }}:</span>
                            <span class="text-gray-600 dark:text-gray-300 ml-1">{{ $slot['items'] }}</span>
                        </div>
                        <span class="shrink-0 font-bold text-emerald-600 dark:text-emerald-400">{{ $slot['cal'] }}</span>
                    </div>
                @endforeach
            </div>

            {{-- Daily Ritual Strip --}}
            <div class="grid grid-cols-3 gap-2 text-center text-[11px] pt-1">
                <div class="rounded-xl border border-gray-100 dark:border-gray-700 py-2 px-1">
                    <div class="font-extrabold text-gray-800 dark:text-gray-100">💧 6 / 8</div>
                    <div class="text-gray-500 dark:text-gray-400">{{ $isBn ? 'পানি (গ্লাস)' : 'Water' }}</div>
                </div>
                <div class="rounded-xl border border-gray-100 dark:border-gray-700 py-2 px-1">
                    <div class="font-extrabold text-gray-800 dark:text-gray-100">🕌 5 / 5</div>
                    <div class="text-gray-500 dark:text-gray-400">{{ $isBn ? 'নামাজ' : 'Prayers' }}</div>
                </div>
                <div class="rounded-xl border border-gray-100 dark:border-gray-700 py-2 px-1">
                    <div class="font-extrabold text-gray-800 dark:text-gray-100">😴 7.5h</div>
                    <div class="text-gray-500 dark:text-gray-400">{{ $isBn ? 'ঘুম' : 'Sleep' }}</div>
                </div>
            </div>
        </div>
    </section>

    {{-- Expanded 8-Card Features Grid --}}
    <div class="mt-10">
        <h2 class="text-xl font-bold text-gray-900 dark:text-white text-center">
            {{ $isBn ? 'সুস্থ জীবনের সব টুলস এক জায়গায়' : 'Everything you need to thrive' }}
        </h2>
        <p class="text-center text-sm text-gray-500 dark:text-gray-400 mt-1 mb-6">
            {{ $isBn ? 'দৈনিক খাবার, ইবাদত, অভ্যাস ও স্বাস্থ্য বিশ্লেষণের পরিপূর্ণ টুলকিট।' : 'A complete wellness, nutrition, and habit toolkit in your pocket.' }}
        </p>

        <div class="grid grid-cols-2 gap-3">
            @foreach($features as $f)
                <div class="bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-100 dark:border-gray-700 hover:border-emerald-200 dark:hover:border-emerald-800 transition-colors">
                    <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 flex items-center justify-center text-2xl mb-3">
                        {{ $f['icon'] }}
                    </div>
                    <h3 class="font-bold text-gray-800 dark:text-gray-100 text-sm">{{ $f['title'] }}</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 leading-relaxed">{{ $f['desc'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    {{-- How it works --}}
    <div class="mt-10">
        <h2 class="text-xl font-bold text-gray-900 dark:text-white text-center mb-6">
            {{ $isBn ? 'কীভাবে কাজ করে' : 'How it works' }}
        </h2>
        <div class="space-y-3">
            @foreach($steps as $step)
                <div class="flex items-start gap-4 bg-white dark:bg-gray-800 rounded-2xl p-4 border border-gray-100 dark:border-gray-700">
                    <div class="shrink-0 w-9 h-9 rounded-full bg-primary text-white font-bold flex items-center justify-center">{{ $step['n'] }}</div>
                    <div>
                        <h3 class="font-bold text-gray-800 dark:text-gray-100 text-sm">{{ $step['title'] }}</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 leading-relaxed">{{ $step['desc'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- FAQ Section --}}
    <div class="mt-10">
        <h2 class="text-xl font-bold text-gray-900 dark:text-white text-center mb-4">
            {{ $isBn ? 'সচরাচর জিজ্ঞাসিত প্রশ্ন (FAQ)' : 'Frequently asked questions' }}
        </h2>
        <div class="space-y-3">
            @foreach($faqs as $faq)
                <details class="ob-faq bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 overflow-hidden">
                    <summary class="flex items-center justify-between gap-3 p-4 cursor-pointer text-sm font-bold text-gray-800 dark:text-gray-100">
                        <span>{{ $faq['q'] }}</span>
                        <span class="ob-faq-chevron shrink-0 text-gray-400">▾</span>
                    </summary>
                    <div class="px-4 pb-4 text-xs text-gray-500 dark:text-gray-400 leading-relaxed border-t border-gray-100 dark:border-gray-700 pt-3">
                        {{ $faq['a'] }}
                    </div>
                </details>
            @endforeach
        </div>
    </div>

    {{-- Final CTA --}}
    <div class="mt-10 bg-gradient-to-br from-emerald-500 to-emerald-700 rounded-3xl p-7 text-center shadow-lg shadow-emerald-500/30">
        <h2 class="text-xl font-extrabold text-white">
            {{ $isBn ? 'আজই শুরু করুন আপনার সুস্থ ও ভারসাম্যপূর্ণ পথচলা' : 'Start your wellness journey today' }}
        </h2>
        <p class="text-emerald-50 text-sm mt-2 mb-5">
            {{ $isBn ? 'এখনই ফ্রি জয়েন করুন এবং প্রতিদিনের ভালো অভ্যাস গড়ে তুলুন।' : 'Join now and take the first step toward a healthier, more balanced you.' }}
        </p>
        @if($canRegister)
            <a href="{{ route('register') }}" class="inline-block bg-white text-emerald-700 font-bold py-3 px-8 rounded-2xl hover:bg-emerald-50 transition-colors">
                {{ $isBn ? 'ফ্রি অ্যাকাউন্ট তৈরি করুন' : 'Create free account' }}
            </a>
        @else
            <a href="{{ route('login') }}" class="inline-block bg-white text-emerald-700 font-bold py-3 px-8 rounded-2xl hover:bg-emerald-50 transition-colors">
                {{ __('messages.login') }}
            </a>
        @endif
    </div>

    <p class="text-center text-[11px] text-gray-400 dark:text-gray-500 mt-8">
        &copy; {{ date('Y') }} {{ $appName }}. {{ $isBn ? 'আপনার সুস্থতার জন্য নির্মিত।' : 'Crafted for your wellbeing.' }}
    </p>
</div>
@endsection
