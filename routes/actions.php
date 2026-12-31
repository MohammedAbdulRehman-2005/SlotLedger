<?php

declare(strict_types=1);
use App\Http\BookingController;
use App\Http\PaymentController;
use App\Http\Reports;
use Illuminate\Support\Facades\Route;

Route::post('events/{event}/book', [BookingController::class, 'store'])->middleware('throttle:30,1,booking');
Route::post('bookings/{id}/confirm', [BookingController::class, 'confirm']);
Route::delete('bookings/{id}', [BookingController::class, 'cancel']);
Route::post('bookings/{id}/order', [PaymentController::class, 'order'])->middleware('throttle:10,1,checkout');
Route::post('bookings/{id}/verify', [PaymentController::class, 'verify'])->middleware('throttle:10,1,checkout');

Route::get('bookings', [Reports::class, 'mine']);
Route::get('events/{event}/report', [Reports::class, 'report']);
Route::get('events/{event}/export', [Reports::class, 'csv']);
Route::post('events/{event}/checkin', [Reports::class, 'checkin']);
Route::get('admin', [Reports::class, 'admin']);
