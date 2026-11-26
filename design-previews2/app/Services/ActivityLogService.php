<?php
namespace App\Services;
use App\Models\ActivityLog; use App\Models\User;
class ActivityLogService { public function record(?User $user,string $action,string $description=''):void { ActivityLog::create(['user_id'=>$user?->id,'action'=>$action,'description'=>$description]); } }
