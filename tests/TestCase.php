<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use ZipArchive;

abstract class TestCase extends BaseTestCase
{
    /** File .zip asli (berisi dokumen) untuk unggah berkas visa: server menolak file yang hanya diganti namanya / rusak */
    protected function realZip(string $name = 'berkas.zip'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('paspor.jpg', 'gambar-paspor');
        $zip->addFromString('ktp.pdf', '%PDF-1.4 ktp');
        $zip->close();

        return new UploadedFile($path, $name, 'application/zip', null, true);
    }
}
