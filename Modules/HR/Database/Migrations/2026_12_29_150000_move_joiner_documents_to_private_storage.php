<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

class MoveJoinerDocumentsToPrivateStorage extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $from = storage_path('app/public/Employee-Documents-Details');
        $to = storage_path('app/Employee-Documents-Details');

        if (! File::isDirectory($from)) {
            return;
        }

        // Moving the whole folder keeps its owner, so the web server can still save new documents in it.
        if (! File::exists($to) && @rename($from, $to)) {
            return;
        }

        if (File::isDirectory($to)) {
            foreach (File::files($from) as $file) {
                $target = $to . '/' . $file->getFilename();
                File::exists($target) || @rename($file->getPathname(), $target);
            }
            @rmdir($from);
        }

        if (File::isDirectory($from)) {
            throw new RuntimeException('Joiner documents were not all moved. Check the owner of the storage folder.');
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // The documents stay private when the migration is rolled back.
    }
}
