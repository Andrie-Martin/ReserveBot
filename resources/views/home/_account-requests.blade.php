{{-- An Admin's home: other Admins asking to change this Admin's account (App\Services\AdminChanges). Nothing changes
     until Approve is pressed here or in the email; Decline leaves everything as it is. Needs $accountRequests. --}}
<x-ui.card class="rb-dashboard__requests" id="account-requests" aria-labelledby="account-requests-title">
  <h2 id="account-requests-title">Requests about your account <span class="count">{{ $accountRequests->count() }}</span></h2>
  <p class="rb-requests__intro">Another Admin wants to change your Admin account. Nothing changes unless you approve. A request you don’t answer ends after {{ \App\Models\AccountChangeRequest::DAYS }} days.</p>
  <ul class="rb-requests">
    @foreach ($accountRequests as $item)
      <li class="rb-requests__item" id="account-request-{{ $item->id }}">
        <p class="rb-requests__who"><strong>{{ $item->requester->name }}</strong> <span class="muted">({{ $item->requester->department->name }})</span> asks to:</p>
        <ul class="rb-requests__lines">
          @foreach ($item->lines() as $line)
            <li>{{ $line }}</li>
          @endforeach
        </ul>
        <p class="rb-requests__when">Asked {{ $item->created_at->format('M j, g:i A') }} · ends {{ $item->expires_at->format('M j, g:i A') }} if you don’t answer</p>
        <div class="rb-requests__actions">
          <form method="post" action="{{ route('account-requests.approve', $item) }}"
                @if ($item->endsLogin()) onsubmit="return confirm({{ \Illuminate\Support\Js::from($item->action === 'delete' ? 'Approve deleting your account? You’ll be logged out.' : 'Approve turning your account off? You’ll be logged out.') }})" @endif>
            @csrf
            <x-ui.button type="submit" variant="primary" size="compact">Approve<span class="sr-only"> {{ $item->requester->name }}’s request</span></x-ui.button>
          </form>
          <form method="post" action="{{ route('account-requests.decline', $item) }}">
            @csrf
            <x-ui.button type="submit" variant="secondary" size="compact">Decline<span class="sr-only"> {{ $item->requester->name }}’s request</span></x-ui.button>
          </form>
        </div>
      </li>
    @endforeach
  </ul>
</x-ui.card>
