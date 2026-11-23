@extends('layouts.master') @section('title','Staff Accounts') @section('contents')
<h4>Staff Accounts</h4>@include('restaurant.partials.alerts')
<div class="box mb-4">
    <div class="box-body">
        <form method="POST" action="{{ route('restaurant.users.store') }}" class="grid gap-3 md:grid-cols-4">
            @csrf
            <label for="staff-name" class="sr-only">Full name</label>
            <input id="staff-name" name="name" value="{{ old('name') }}" class="form-control" placeholder="Full name" required>

            <label for="staff-email" class="sr-only">Email</label>
            <input id="staff-email" name="email" type="email" value="{{ old('email') }}" class="form-control" placeholder="Email" required>

            <label for="staff-password" class="sr-only">Temporary password</label>
            <input id="staff-password" name="password" type="password" autocomplete="new-password" class="form-control" placeholder="Temporary password" required>

            <label for="staff-role" class="sr-only">Role</label>
            <select id="staff-role" name="role" class="form-control">
                <option value="cashier" @selected(old('role', 'cashier') === 'cashier')>Cashier</option>
                <option value="manager" @selected(old('role') === 'manager')>Manager</option>
                <option value="admin" @selected(old('role') === 'admin')>Admin</option>
            </select>

            <button type="submit" class="ti-btn ti-btn-primary">Create Staff Account</button>
        </form>
    </div>
</div>
<div class="box"><div class="box-body"><table class="table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead><tbody>@foreach($users as $u)<tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ ucfirst($u->role) }}</td><td>{{ ucfirst($u->status) }}</td><td><form method="POST" action="{{ route('restaurant.users.toggle',$u) }}">@csrf @method('PATCH')<button class="ti-btn ti-btn-secondary">{{ $u->status==='active'?'Deactivate':'Activate' }}</button></form></td></tr>@endforeach</tbody></table>{{ $users->links() }}</div></div>@endsection
