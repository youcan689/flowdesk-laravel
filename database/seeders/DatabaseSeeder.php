<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $org = Organization::firstOrCreate(['slug' => 'northstar-demo'], ['name' => 'Northstar Tech']);
        $user = User::firstOrCreate(['email' => 'demo@flowdesk.test'], ['organization_id' => $org->id, 'name' => 'Jamie Chen', 'password' => Hash::make('password')]);
        $user->organizations()->syncWithoutDetaching([$org->id => ['role' => 'owner']]);
        foreach ([
            ['登入驗證信未收到', '建立新帳號後沒有收到驗證信，請協助確認寄送狀況。', 'high', 'account', 'open'],
            ['API 回傳 429 錯誤', '同步客戶資料時偶爾收到 rate limit，想了解目前的呼叫限制。', 'normal', 'technical', 'in_progress'],
            ['詢問團隊方案帳單', '請提供年度方案報價與發票資訊。', 'low', 'billing', 'resolved'],
        ] as $i => $item) {
            Ticket::firstOrCreate(['organization_id' => $org->id, 'number' => 'TK-DEMO'.($i + 1)], ['requester_id' => $user->id, 'subject' => $item[0], 'description' => $item[1], 'priority' => $item[2], 'category' => $item[3], 'status' => $item[4]]);
        }
    }
}
