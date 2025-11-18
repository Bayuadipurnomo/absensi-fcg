use 
AppHttpControllersFaceRecognitionController;

Route::post('/store-embedding', [FaceRecognitionController::class, 'storeEmbedding']);
Route::get('/embeddings', [FaceRecognitionController::class, 'getEmbeddings']);
Route::post('/mark', [FaceRecognitionController::class, 'mark']);