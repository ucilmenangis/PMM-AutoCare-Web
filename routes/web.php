<?php

use Illuminate\Support\Facades\Route;

// Halaman Dashboard Admin Utama
Route::get('/', function () {
    return view('index');
});

Route::get('/admin/dashboard', function () {
    return view('index');
});

// Halaman Manajemen Slot & Jadwal Servis (Modul Schedule)
Route::get('/admin/slot', function () {
    return view('schedule.index');
});

Route::get('/schedule', function () {
    return view('schedule.index');
});
