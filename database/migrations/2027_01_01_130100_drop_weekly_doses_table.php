<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DropWeeklyDosesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists('weekly_doses');
    }

    /**
     * Reverse the migrations.
     *
     * This brings back an empty table. The old rows are gone for good.
     *
     * @return void
     */
    public function down()
    {
        Schema::create('weekly_doses', function (Blueprint $table) {
            $table->increments('id');
            $table->text('description');
            $table->string('url');
            $table->string('recommended_by');
            $table->timestamps();
        });
    }
}
