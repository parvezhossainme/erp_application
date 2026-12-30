<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeeFile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class EmployeeFilesSeeder extends Seeder
{
    public function run(): void
    {
        $employee = Employee::query()->where('employee_code', 'EMP-07')->first();
        if (! $employee) {
            $this->command?->warn('Skipping employee file: run EmployeeInfoSeeder first (EMP-07 missing).');

            return;
        }

        // Create a real harmless placeholder file on the private upload disk
        // (the same disk EmployeeFileService downloads from).
        $path = 'employee-documents/demo-emp-07-note.txt';
        $contents = "Demo employee document. Not an identity document.\n";
        Storage::disk(config('filesystems.uploads.private_disk', 'local'))->put($path, $contents);

        $file = EmployeeFile::query()->firstOrNew([
            'employee_id' => $employee->id,
            'file_path' => $path,
        ]);

        $file->fill([
            'document_type' => 'other',
            'title' => 'Demo note',
            'file_name' => 'demo-emp-07-note.txt',
            'mime_type' => 'text/plain',
            'file_size' => strlen($contents),
            'uploaded_by' => User::query()->oldest('id')->value('id'),
        ])->save();
    }
}
