<?php

namespace App\Http\Resources;

class PatientSharesCollection extends PatientPaginatedCollection
{
    public $collects = PatientShareResource::class;
}
