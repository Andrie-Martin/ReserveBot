@props(['variant' => 'banner'])
{{-- "Install as an app". Hidden until js/pwa.js decides how this browser can install and shows one of the three
     [data-rb-install-mode] blocks: native (Install button), ios (Safari steps), ios-other (open in Safari).
     Variants: banner (dismissible, Home), card (My account), inline (one line under the login card). --}}
@php
  $variant = in_array($variant, ['banner', 'card', 'inline'], true) ? $variant : 'banner';
  $id = 'rb-install-'.$variant;
@endphp
<section hidden data-rb-install="{{ $variant }}" aria-label="Install ReserveBot" {{ $attributes->class(['rb-install', 'rb-install--'.$variant, 'rb-ui']) }}>
  <div class="rb-install__text">
    <div data-rb-install-mode="native" hidden>
      <p class="rb-install__title">Install ReserveBot</p>
      <p class="rb-install__lede">Add it to your home screen or desktop to open it like an app, full screen and one tap away.</p>
    </div>
    <div data-rb-install-mode="ios" hidden>
      <p class="rb-install__title">Add ReserveBot to your home screen</p>
      <ol class="rb-install__steps">
        <li>Tap the <strong>Share</strong> button in Safari’s toolbar.</li>
        <li>Choose <strong>Add to Home Screen</strong>, then tap <strong>Add</strong>.</li>
      </ol>
    </div>
    <div data-rb-install-mode="ios-other" hidden>
      <p class="rb-install__title">Add ReserveBot to your home screen</p>
      <p class="rb-install__lede">Open this page in <strong>Safari</strong>, then tap Share and <strong>Add to Home Screen</strong>. Other iPhone browsers cannot install apps.</p>
    </div>
  </div>
  <div class="rb-install__actions">
    <button type="button" class="rb-button rb-button--secondary rb-button--regular" data-rb-install-action hidden>Install app</button>
    @if ($variant === 'banner')
      <button type="button" class="rb-install__dismiss" data-rb-install-dismiss aria-label="Dismiss install suggestion">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
      </button>
    @endif
  </div>
</section>
