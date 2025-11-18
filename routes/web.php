<?php

use App\Http\Controllers\FaceRecognitionController;

Route::get('/attendance', [FaceRecognitionController::class, 'showForm']);