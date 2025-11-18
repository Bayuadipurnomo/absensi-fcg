<?php

namespace AppModels;

use IlluminateDatabaseEloquentModel;

class FaceEmbedding extends Model
{
    protected $fillable = ['user_id', 'descriptor', 'label'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // helper untuk decode JSON descriptor
    public function getDescriptorArrayAttribute()
    {
        return json_decode($this->descriptor, true);
    }
}