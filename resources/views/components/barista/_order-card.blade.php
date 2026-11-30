@php
    $isFutureMeeting = $order->order_type === 'meeting'
        && $order->delivery_time
        && $order->delivery_time->isAfter(today()->endOfDay());
    $isAsapQuick = in_array($order->order_type, ['instant', 'extend']) && $order->estimated_wait_minutes !== null;
    $isLaterTodayQuick = $order->order_type === 'instant' && $order->estimated_wait_minutes === null;

    $isOverdue = $order->delivery_time
        && now()->greaterThan($order->delivery_time)
        && in_array($order->status, ['approved', 'preparing']);
    $minutesLate = $isOverdue ? max(1, (int) now()->diffInMinutes($order->delivery_time)) : 0;
    $isOldOrder = !$order->created_at->isToday();
@endphp
<div wire:key="barista-order-{{ $order->id }}"
     class="cbvh-fade-slide bg-white dark:bg-[#241C19] rounded-2xl md:rounded-3xl border-2 md:border-4 {{ $isOverdue ? 'border-rose-500 ring-4 ring-rose-500/25 shadow-lg' : ($order->status === 'in_delivery' ? 'border-blue-500 opacity-85' : ($isFutureMeeting ? 'border-[#D8C8BE] opacity-85' : ($order->status === 'preparing' ? 'border-[#9E6B55]' : 'border-amber-400'))) }} shadow-md flex flex-col justify-between overflow-hidden transition-colors">

    <!-- Status Color Banner -->
    <div class="px-3.5 py-2 md:px-5 md:py-3 flex flex-wrap items-center justify-between gap-1.5 {{ $isOverdue ? 'bg-rose-600 text-white' : ($order->status === 'in_delivery' ? 'bg-blue-600 text-white' : ($order->status === 'preparing' ? 'bg-[#9E6B55] text-white' : 'bg-amber-400 text-[#2C211C]')) }}">
        <span class="text-sm md:text-base font-black tracking-wide uppercase">
            @if($isOverdue)
                🚨 {{ __('cbvh.banner_overdue') }} (+{{ $minutesLate }}m)
            @elseif($order->status === 'approved')
                <span class="inline-flex items-center gap-1 animate-pulse">🔔 {{ __('cbvh.banner_new') }}</span>
            @elseif($order->status === 'preparing')
                👨‍🍳 {{ __('cbvh.banner_making') }}
            @else
                🚚 {{ __('cbvh.banner_delivery') }}
            @endif
        </span>
        <div class="flex items-center space-x-1.5 md:space-x-2">
            @if($isOldOrder)
                <span class="px-2 py-0.5 rounded-full bg-black/40 text-amber-200 border border-amber-300/40 text-[11px] md:text-xs font-black">
                    ⚠️ {{ $order->created_at->diffForHumans() }}
                </span>
            @endif
            @if($order->order_type === 'extend')
                <span class="px-2 py-0.5 rounded-full bg-purple-600 text-white text-xs md:text-sm font-black">
                    🔄 {{ __('cbvh.extra_badge') }}
                </span>
            @endif
            @if($order->order_type === 'recurring')
                <span class="px-2 py-0.5 rounded-full bg-indigo-600 text-white text-xs md:text-sm font-black">
                    🗓️ {{ __('cbvh.recurring_badge') }}
                </span>
            @endif
            @if(in_array($order->order_type, ['meeting', 'recurring']) && $order->delivery_time)
                <span class="px-2 py-0.5 rounded-full text-xs md:text-sm font-black {{ $order->delivery_time->isToday() ? 'bg-emerald-600 text-white' : 'bg-white/90 text-[#2C211C]' }}">
                    {{ $order->delivery_time->isToday() ? __('cbvh.today_badge') : __('cbvh.upcoming_badge') }}
                </span>
            @endif
            <span class="text-sm md:text-base font-black opacity-90">#{{ $order->id }}</span>
        </div>
    </div>

    <!-- Branch, Room & Delivery Time (Only what Barista needs) -->
    <div class="px-3.5 pt-3 pb-2.5 md:px-5 md:pt-4 md:pb-3 border-b-2 border-[#FAF6F3] dark:border-[#3D2F29] flex flex-wrap sm:flex-nowrap items-center justify-between gap-2">
        <div class="space-y-0.5 md:space-y-1 min-w-0">
            @if($order->branch && !$order->branch->is_hq)
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg bg-purple-100 border border-purple-300 text-purple-900 text-xs md:text-sm font-black">
                    🚚 {{ __('cbvh.send_to_branch') }}: {{ \App\Support\CbvhLocale::branch($order->branch->name) }}
                </span>
            @elseif($order->branch)
                <div class="text-xs md:text-sm font-bold text-[#9E6B55]">
                    🏢 {{ \App\Support\CbvhLocale::branch($order->branch->name) }}
                </div>
            @endif
            <div class="text-base md:text-xl font-black text-[#2C211C] dark:text-[#F5EDE7] break-words">📍 {{ \App\Support\CbvhLocale::room($order->room?->name) }}</div>
            <div class="text-xs md:text-base font-bold text-[#7C6A60]">
                {{ \App\Support\CbvhLocale::floor($order->room?->floor) }}
            </div>
        </div>
        <div class="w-full sm:w-auto text-left sm:text-right shrink-0 bg-[#FAF6F3] dark:bg-[#1A1412] px-2.5 py-1.5 md:px-3.5 md:py-2 rounded-xl border {{ $isOverdue ? 'border-rose-300 dark:border-rose-800 bg-rose-50/70 dark:bg-rose-950/30' : 'border-[#E8DDD6]' }} space-y-0.5">
            @if($isAsapQuick)
                <div class="text-xs md:text-sm font-black uppercase {{ $isOverdue ? 'text-rose-600 dark:text-rose-400' : 'text-amber-700' }}">
                    ⚡ {{ __('cbvh.barista_asap_badge') }}
                    @if($isOverdue)
                        <span class="text-xs font-black text-rose-600 dark:text-rose-400">(+{{ $minutesLate }}m)</span>
                    @endif
                </div>
                <div class="text-xs md:text-sm font-bold text-[#7C6A60]">
                    {{ __('cbvh.ordered_at') }}: <span class="font-black {{ $isOverdue ? 'text-rose-700 dark:text-rose-300' : 'text-[#835440] dark:text-[#E8CFC1]' }}">{{ $isOldOrder ? $order->created_at->format('M d, h:i A') : \App\Support\CbvhLocale::formatTime($order->created_at) }}</span>
                </div>
            @elseif($isLaterTodayQuick)
                <div class="text-[11px] md:text-xs font-black uppercase {{ $isOverdue ? 'text-rose-600 dark:text-rose-400' : 'text-[#7C6A60]' }}">
                    🕒 {{ __('cbvh.quick_later_today') }}
                    @if($isOverdue)
                        <span class="text-xs font-black text-rose-600 dark:text-rose-400">(+{{ $minutesLate }}m)</span>
                    @endif
                </div>
                <div class="text-sm md:text-base font-black {{ $isOverdue ? 'text-rose-600 dark:text-rose-400' : 'text-[#835440] dark:text-[#E8CFC1]' }}">
                    {{ $order->delivery_time ? ($isOldOrder ? $order->delivery_time->format('M d, h:i A') : \App\Support\CbvhLocale::formatTime($order->delivery_time)) : __('cbvh.now') }}
                </div>
            @else
                <div class="text-[11px] md:text-xs font-black uppercase {{ $isOverdue ? 'text-rose-600 dark:text-rose-400' : 'text-[#7C6A60]' }}">
                    📅 {{ __('cbvh.meeting_time') }}
                    @if($isOverdue)
                        <span class="text-xs font-black text-rose-600 dark:text-rose-400">(+{{ $minutesLate }}m)</span>
                    @endif
                </div>
                <div class="text-sm md:text-base font-black {{ $isOverdue ? 'text-rose-600 dark:text-rose-400' : 'text-[#835440] dark:text-[#E8CFC1]' }}">
                    {{ $order->delivery_time ? \App\Support\CbvhLocale::formatDateTime($order->delivery_time) : __('cbvh.now') }}
                </div>
            @endif
        </div>
    </div>

    <!-- Drink Items -->
    <div class="p-3.5 md:p-5 space-y-2.5 md:space-y-3 flex-1">
        @if($order->extend_reason)
            <div class="px-3 py-1.5 md:py-2 rounded-xl bg-purple-50 border border-purple-200 text-purple-900 text-xs md:text-sm font-bold">
                ⚠️ {{ __('cbvh.reason') }}: {{ __('cbvh.reason_' . $order->extend_reason) }}
            </div>
        @endif

        @foreach($order->items as $it)
            <div class="p-2.5 md:p-3.5 rounded-xl md:rounded-2xl bg-[#FAF6F3] dark:bg-[#1A1412] border border-[#E8DDD6] dark:border-[#3D2F29] space-y-1.5 md:space-y-2">
                <div class="flex items-center space-x-2.5 md:space-x-3">
                    <span class="w-7 h-7 md:w-9 md:h-9 rounded-full bg-[#9E6B55] text-white font-black text-sm md:text-base flex items-center justify-center shrink-0">
                        {{ $it->quantity }}×
                    </span>
                    <span class="font-black text-base md:text-lg text-[#2C211C] dark:text-[#F5EDE7] leading-snug">
                        {{ \App\Support\CbvhLocale::drink($it->drinkItem?->name ?? $it->drink_name_snapshot) }}
                    </span>
                </div>

                @if(!empty($it->selected_options))
                    <div class="flex flex-wrap gap-1.5 pl-9 md:pl-12">
                        @foreach($it->selected_options as $optKey => $optVal)
                            @php
                                $isArr = is_array($optVal);
                                $isKm = app()->getLocale() === 'km';
                                if ($isArr) {
                                    $label = $isKm ? ($optVal['layer_km'] ?? $optVal['layer_en'] ?? ucfirst($optKey)) : ($optVal['layer_en'] ?? $optVal['layer_km'] ?? ucfirst($optKey));
                                    $value = $isKm ? ($optVal['km'] ?? $optVal['en'] ?? '') : ($optVal['en'] ?? $optVal['km'] ?? '');
                                } else {
                                    $label = match($optKey) {
                                        'sugar' => '🍯 ' . __('cbvh.opt_sugar'),
                                        'coffee' => '☕ ' . __('cbvh.opt_coffee'),
                                        'ice' => '🧊 ' . __('cbvh.opt_ice'),
                                        'milk' => '🥛 ' . __('cbvh.opt_milk'),
                                        default => ucfirst($optKey),
                                    };
                                    $value = \App\Support\CbvhLocale::option($optVal);
                                }
                            @endphp
                            <span class="px-2.5 py-0.5 md:px-3 md:py-1 rounded-xl text-xs md:text-sm font-bold bg-white dark:bg-[#241C19] text-[#2C211C] dark:text-[#F5EDE7] border border-[#E8DDD6] dark:border-[#4A3830] shadow-2xs">
                                {{ $label }}: <span class="text-[#9E6B55] dark:text-[#E8CFC1]">{{ $value }}</span>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach

        @if($order->notes)
            <div class="p-2.5 md:p-3 rounded-xl md:rounded-2xl bg-amber-50 border-2 border-amber-200 text-amber-900 text-sm md:text-base font-bold">
                💬 {{ __('cbvh.note_label') }}: "{{ $order->notes }}"
            </div>
        @endif
    </div>

    <!-- Package Action Button (Strictly Step 1 -> Step 2 -> Done) -->
    <div class="p-3.5 pt-1 md:p-5 md:pt-2 space-y-2">
        @if($isFutureMeeting && $order->status === 'approved')
            <div class="w-full py-3 md:py-3.5 px-4 bg-[#F5EDE7] border-2 border-[#D8C8BE] text-[#7C6A60] font-black text-sm md:text-base rounded-xl md:rounded-2xl text-center">
                🔒 {{ __('cbvh.future_meeting_locked') }}
            </div>
        @elseif($order->status === 'approved')
            <button wire:click="acceptOrder({{ $order->id }})"
                    wire:loading.attr="disabled"
                    wire:target="acceptOrder({{ $order->id }})"
                    class="w-full py-3 md:py-4 bg-[#9E6B55] hover:bg-[#835440] active:scale-[0.98] disabled:opacity-60 text-white font-black text-base md:text-lg rounded-xl md:rounded-2xl shadow-md transition cursor-pointer touch-manipulation">
                <span wire:loading.remove wire:target="acceptOrder({{ $order->id }})">👍 {{ __('cbvh.btn_start_making') }}</span>
                <span wire:loading wire:target="acceptOrder({{ $order->id }})">⏳ ...</span>
            </button>
        @elseif($order->status === 'preparing')
            @if($order->order_type === 'recurring')
                <button wire:click="completeOrder({{ $order->id }})"
                        wire:loading.attr="disabled"
                        wire:target="completeOrder({{ $order->id }})"
                        class="w-full py-3 md:py-4 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] disabled:opacity-60 text-white font-black text-base md:text-lg rounded-xl md:rounded-2xl shadow-md transition cursor-pointer touch-manipulation">
                    <span wire:loading.remove wire:target="completeOrder({{ $order->id }})">🏁 {{ __('cbvh.btn_delivered_complete') }}</span>
                    <span wire:loading wire:target="completeOrder({{ $order->id }})">⏳ ...</span>
                </button>
            @else
                <button wire:click="markInDelivery({{ $order->id }})"
                        wire:loading.attr="disabled"
                        wire:target="markInDelivery({{ $order->id }})"
                        class="w-full py-3 md:py-4 bg-blue-600 hover:bg-blue-700 active:scale-[0.98] disabled:opacity-60 text-white font-black text-base md:text-lg rounded-xl md:rounded-2xl shadow-md transition cursor-pointer touch-manipulation">
                    <span wire:loading.remove wire:target="markInDelivery({{ $order->id }})">✅ {{ __('cbvh.btn_out_for_delivery') }}</span>
                    <span wire:loading wire:target="markInDelivery({{ $order->id }})">⏳ ...</span>
                </button>
            @endif
        @elseif($order->status === 'in_delivery')
            @if($order->order_type === 'recurring')
                <button wire:click="completeOrder({{ $order->id }})"
                        wire:loading.attr="disabled"
                        wire:target="completeOrder({{ $order->id }})"
                        class="w-full py-3 md:py-4 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] disabled:opacity-60 text-white font-black text-base md:text-lg rounded-xl md:rounded-2xl shadow-md transition cursor-pointer touch-manipulation">
                    <span wire:loading.remove wire:target="completeOrder({{ $order->id }})">🏁 {{ __('cbvh.btn_delivered_complete') }}</span>
                    <span wire:loading wire:target="completeOrder({{ $order->id }})">⏳ ...</span>
                </button>
            @else
                <div class="p-3 md:p-4 rounded-xl md:rounded-2xl bg-blue-50 border-2 border-blue-300 text-center text-sm md:text-base font-black text-blue-900">
                    🚚 {{ __('cbvh.delivery_done_badge') }}
                </div>
            @endif
        @endif
    </div>
</div>
