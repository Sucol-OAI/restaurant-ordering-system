<?php
namespace App\Http\Controllers;
use Illuminate\Http\RedirectResponse;
class UserManagementController extends Controller {
 public function index():RedirectResponse { return redirect()->route('restaurant.users'); }
}
