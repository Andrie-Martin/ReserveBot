{{-- Phone bottom bar for Lab staff and Admins (CSS shows it only in the mobile layout; Reps' own sidebar is their bar).
     The three links come from $navigation; "More" is a second control for the header's menu, so Home, Records, Manage rooms,
     Equipment, Accounts, Departments, the account and Log out stay one tap away. --}}
@php
  $byIcon = collect($navigation)->keyBy('icon');
  $quick = collect(['today', 'requests', 'rooms'])->map(fn ($icon) => $byIcon[$icon]);
  $moreActive = ! $quick->contains('active', true);
@endphp
<div class="rb-quick rb-ui" id="rb-quick-navigation">
  <nav aria-label="Quick">
    <ul class="rb-navigation__list">
      @foreach ($quick as $item)
        <li><x-ui.nav-item :href="$item['href']" :label="$item['label']" :mobile="$item['mobile'] ?? $item['label']"
            :icon="$item['icon']" :active="$item['active']" :count="$item['count'] ?? 0" /></li>
      @endforeach
      <li>
        <button type="button" @class(['rb-nav-item', 'rb-nav-item--more', 'rb-nav-item--active' => $moreActive]) data-rb-menu-toggle aria-expanded="false" aria-controls="rb-account-controls rb-navigation">
          <svg class="rb-nav-item__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3" /></svg>
          <span class="rb-nav-item__mobile">More</span><span class="sr-only"> menu: account and navigation</span>
        </button>
      </li>
    </ul>
  </nav>
</div>
