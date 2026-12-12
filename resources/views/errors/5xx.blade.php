{{-- Any other server error without a page of its own (502, 504, and so on). --}}
@extends('errors.layout')

@section('code', $exception->getStatusCode())
@section('title', __('Something went wrong'))
@section('message', 'Please try again in a few minutes, or call the shop to book.')
