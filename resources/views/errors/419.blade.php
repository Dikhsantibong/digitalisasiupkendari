@php
    $errorCode = 419;
    $definition = \App\Support\ErrorPage::definition($errorCode);
    $detail = \App\Support\ErrorPage::customDetail($errorCode, $exception ?? null);
@endphp
@extends('errors.layout')
