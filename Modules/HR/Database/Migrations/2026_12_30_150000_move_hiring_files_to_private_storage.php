<?php

use Illuminate\Database\Migrations\Migration;

class MoveHiringFilesToPrivateStorage extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $resumesMoved = $this->moveFolder(storage_path('app/public/resume'), storage_path('app/resume'));
        $lettersMoved = $this->moveFolder(storage_path('app/public/offer-letters'), storage_path('app/offer-letters'));

        if (! $resumesMoved || ! $lettersMoved) {
            throw new RuntimeException('Hiring files were not all moved. Check the owner of the storage folder.');
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // The files stay private when the migration is rolled back.
    }

    private function moveFolder(string $from, string $to): bool
    {
        if (! is_dir($from)) {
            return true;
        }

        // Moving the whole folder keeps its owner, so the web server can still save new files in it.
        if (! file_exists($to) && @rename($from, $to)) {
            return true;
        }

        if (! is_dir($to)) {
            return false;
        }

        foreach (array_diff(scandir($from), ['.', '..']) as $name) {
            $source = $from . '/' . $name;
            if (is_dir($source)) {
                $this->moveFolder($source, $to . '/' . $name);
                continue;
            }

            // Two different files can share a name. Keep both.
            $target = $to . '/' . (file_exists($to . '/' . $name) ? uniqid() . '-' : '') . $name;
            @rename($source, $target);
        }

        return @rmdir($from);
    }
}
