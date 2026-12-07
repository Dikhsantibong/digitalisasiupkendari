@php
    $errorCode = 404;
    $definition = \App\Support\ErrorPage::definition($errorCode);
    $detail = \App\Support\ErrorPage::customDetail($errorCode, $exception ?? null);
@endphp
@extends('errors.layout')
