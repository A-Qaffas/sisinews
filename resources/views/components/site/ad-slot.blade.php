{{-- <x-site.ad-slot name="home_middle" />: see site/partials/ad-slot.blade.php. Renders nothing while the slot is off. --}}
@props(['name'])
@include('site.partials.ad-slot', ['name' => $name])
