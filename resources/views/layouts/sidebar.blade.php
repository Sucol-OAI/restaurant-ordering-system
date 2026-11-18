<div class="main-sidebar-header"><a href="{{ route('dashboard') }}" class="header-logo"><span class="fw-bold">Restaurant POS</span></a></div>
<div class="main-sidebar" id="sidebar-scroll"><nav class="main-menu-container"><ul class="main-menu">
<li class="slide__category"><span class="category-name">MAIN</span></li>
<li class="slide"><a href="{{ route('dashboard') }}" class="side-menu__item"><span class="side-menu__label">Dashboard</span></a></li>
<li class="slide"><a href="{{ route('restaurant.orders') }}" class="side-menu__item"><span class="side-menu__label">Orders & Payments</span></a></li>
@if(auth()->user()->isAdmin())
<li class="slide__category"><span class="category-name">ADMINISTRATION</span></li>
<li class="slide"><a href="{{ route('restaurant.users') }}" class="side-menu__item"><span class="side-menu__label">Staff Accounts</span></a></li>
<li class="slide"><a href="{{ route('restaurant.categories') }}" class="side-menu__item"><span class="side-menu__label">Categories</span></a></li>
<li class="slide"><a href="{{ route('restaurant.menu') }}" class="side-menu__item"><span class="side-menu__label">Menu Items</span></a></li>
<li class="slide"><a href="{{ route('restaurant.reports') }}" class="side-menu__item"><span class="side-menu__label">Reports</span></a></li>
<li class="slide"><a href="{{ route('restaurant.logs') }}" class="side-menu__item"><span class="side-menu__label">Activity Logs</span></a></li>
@endif
</ul></nav></div>
