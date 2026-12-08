<?php

namespace App\Recruitment\Models;

/** SAMPLE model: a table in this project's own database (talent_recruitment). Copy this shape for new models. */
class ExampleModel extends ParentModel
{
	protected $fillable = ['name', 'description', 'created_by', 'updated_by'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'examples';
	}
}
