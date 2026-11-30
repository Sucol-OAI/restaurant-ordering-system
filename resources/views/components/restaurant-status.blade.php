@props(['name', 'icon' => null])
<span @class(['status', 'status-'.str($name)->lower()->replace(' ', '-'), 'status-with-icon' => $icon])>@if($icon)<x-restaurant-icon :name="$icon" :size="14" /> @endif{{ ucfirst($name) }}</span>
