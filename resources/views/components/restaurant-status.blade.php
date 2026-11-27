@props(['name'])
<span class="status status-{{ str($name)->lower()->replace(' ', '-') }}">{{ ucfirst($name) }}</span>
