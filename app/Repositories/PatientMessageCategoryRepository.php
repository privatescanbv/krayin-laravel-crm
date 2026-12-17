<?php

namespace App\Repositories;

use App\Models\PatientMessageCategory;
use Webkul\Core\Eloquent\Repository;

class PatientMessageCategoryRepository extends Repository
{
    protected $fieldSearchable = ['name'];

    public function model(): string
    {
        return PatientMessageCategory::class;
    }
}
