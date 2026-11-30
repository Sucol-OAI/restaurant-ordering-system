@unless($inDrawer ?? false)
    <a class="utility-menu-button" href="{{ route('profile.edit') }}"><x-restaurant-icon name="user" /> My Profile</a>
@endunless
<button class="utility-menu-button" type="button" data-theme-toggle>
    <x-restaurant-icon name="moon" /> Theme <span data-theme-label>Dark</span>
</button>
<a class="utility-menu-button" href="{{ route('profile.edit') }}#profile/preferences"><x-restaurant-icon name="sliders" /> Preferences</a>
@unless($inDrawer ?? false)
    <div class="utility-divider"></div>
@endunless
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button class="utility-menu-button" type="submit" name="terminal" value="lock"><x-restaurant-icon name="logout" /> Lock / Switch account</button>
    <button class="utility-menu-button" type="submit"><x-restaurant-icon name="logout" /> {{ $staff->isKitchenStaff() ? 'Sign out' : 'Logout' }}</button>
</form>
