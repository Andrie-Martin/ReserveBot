{{-- A person's photo, only when one is uploaded: <x-avatar :user="$user" size="md" />. No initials circle. Pass :none="true" where the photo
     identifies the borrower (hand-out, review) to say "No photo" in words. Only show it where the viewer may see the photo
     (their own, or staff looking at their department's people): PhotoController checks it too. --}}
@props(['user', 'size' => 'sm', 'none' => false])
@if ($user->photo_path)
  <img {{ $attributes->class(['avatar', 'avatar-'.$size]) }} src="{{ $user->photoUrl() }}" alt="" loading="lazy">
@elseif ($none)
  <span {{ $attributes->class(['avatar-none-text']) }}>No photo</span>
@endif
