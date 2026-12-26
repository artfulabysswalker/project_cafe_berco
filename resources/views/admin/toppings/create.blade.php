@extends('dashboard')

@section('page-title', 'Add Topping')
@section('breadcrumb', 'Toppings')

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-semibold text-stone-900 tracking-tight">Add Topping</h2>
            <p class="text-xs font-mono text-stone-500 mt-1">
                Create a topping with three sizes, individual prices, and menu assignments.
            </p>
        </div>

        <a href="{{ route('admin.toppings.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border border-stone-300 bg-white text-xs font-mono text-stone-700 hover:bg-stone-100 transition-colors">
            <i class="fas fa-arrow-left"></i>
            Back to toppings
        </a>
    </div>

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-semibold mb-1">Please fix the following errors:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('admin.toppings.store') }}"
          method="POST"
          enctype="multipart/form-data">
        @csrf
        @include('admin.toppings._form', ['topping' => null, 'buttonText' => 'Save Topping'])
    </form>
</div>
@endsection