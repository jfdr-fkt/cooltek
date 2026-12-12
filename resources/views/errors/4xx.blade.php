{{-- Any other request error without a page of its own (405, 413, and so on). --}}
@extends('errors.layout')

@section('code', $exception->getStatusCode())
@section('title', __('That did not work'))
@section('message', 'The page could not do that. Go back and try again, or start from the booking page.')
