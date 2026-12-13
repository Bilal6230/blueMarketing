<?php
namespace App\Support\Crm;

final class IdentityReviewRequired extends \Illuminate\Validation\ValidationException
{
    public array $candidateIds = [];
}
