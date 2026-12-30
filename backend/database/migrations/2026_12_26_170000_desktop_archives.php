<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('desktop_archives',function(Blueprint $t){
            $t->unsignedBigInteger('lab_id');
            $t->char('device',64);
            $t->string('bucket',48);
            $t->unsignedBigInteger('page');
            $t->char('digest',64);
            $t->longText('payload');
            $t->timestamp('updated_at');
            $t->primary(['lab_id','device','bucket','page']);
        });
    }
    public function down():void {Schema::dropIfExists('desktop_archives');}
};