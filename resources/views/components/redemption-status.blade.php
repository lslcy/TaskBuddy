@props(['status'])

<span class="inventory-pill tone-{{ $status->tone() }}">{{ $status->label() }}</span>
