<?php
namespace App\Exceptions;
final class ApiError extends \RuntimeException {
    public function __construct(public int $status,public string $codeName,string $message='') {parent::__construct($message?:$codeName);}
}
