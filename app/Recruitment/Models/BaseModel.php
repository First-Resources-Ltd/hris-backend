<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Model;

class BaseModel extends Model
{
    protected static function boot()
    {
        parent::boot();

        // Creating event
        static::creating(function ($model) {
            $user = auth('sanctum')->user();
            if ($user) {
				$attributes = $model->getAttributes();
            	if (array_key_exists('created_by', $attributes)) {
					$model->created_by = $user->id;
				}
            }
        });

        // Updating event
        static::updating(function ($model) {
            $user = auth('sanctum')->user();
            if ($user) {
				$attributes = $model->getAttributes();
            	if (array_key_exists('updated_by', $attributes)) {
					$model->updated_by = $user->id;
				}
            }
        });
    }
}
