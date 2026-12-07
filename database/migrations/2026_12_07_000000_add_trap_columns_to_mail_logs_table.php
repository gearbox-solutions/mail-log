<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('mail_logs', function (Blueprint $table) {
            $table->json('trapped_recipients')->nullable()->comment('Recipient addresses held back by the mail trap');
            $table->string('trap_redirected_to')->nullable()->comment('Address trapped recipients were redirected to');
        });
    }

    public function down()
    {
        Schema::table('mail_logs', function (Blueprint $table) {
            $table->dropColumn(['trapped_recipients', 'trap_redirected_to']);
        });
    }
};
