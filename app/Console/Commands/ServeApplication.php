<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand;
use RuntimeException;

class ServeApplication extends ServeCommand
{
    protected function serverCommand()
    {
        // Uploads are received before Laravel boots. These settings must belong
        // to the PHP server child, independently of the parent's TEMP/TMP values.
        $directory = storage_path('app/private/php-uploads');
        if (is_link($directory)
            || (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory))
            || !is_writable($directory)) {
            throw new RuntimeException('Temporary upload storage is unavailable. Check the application storage permissions.');
        }

        $command = parent::serverCommand();
        array_splice($command, 1, 0, [
            '-d', 'upload_max_filesize=8M',
            '-d', 'post_max_size=10M',
            '-d', 'upload_tmp_dir='.realpath($directory),
            '-d', 'max_execution_time=240',
        ]);

        return $command;
    }
}
