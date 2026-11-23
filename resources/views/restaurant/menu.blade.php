@extends('layouts.master')

@section('title', 'Menu Items')

@section('contents')
    @php
        $submittedForm = old('_menu_form');
        $editFormHasErrors = $errors->any() && $items->contains(fn ($item) => $submittedForm === 'menu-edit-'.$item->id);
    @endphp

    <style>
        @media (min-width: 768px) {
            .menu-item-fields {
                grid-template-columns: repeat(6, minmax(0, 1fr));
            }
        }

        .menu-image-frame {
            display: grid;
            flex: none;
            place-items: center;
            width: 3rem;
            height: 3rem;
            overflow: hidden;
            border-radius: .5rem;
            background: rgb(var(--default-background));
            color: rgb(var(--text-muted));
        }

        .menu-image-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .menu-item-copy {
            min-width: 8rem;
            max-width: 28rem;
            overflow-wrap: anywhere;
        }

        .menu-edit-dialog {
            position: fixed;
            inset: 0;
            width: min(44rem, calc(100% - 2rem));
            max-height: calc(100dvh - 2rem);
            margin: auto;
            padding: 0;
            border-radius: .625rem;
            background: transparent;
            color: inherit;
        }

        .menu-edit-dialog::backdrop {
            background: rgb(15 23 42 / .6);
        }

        .menu-edit-dialog .box {
            margin-bottom: 0;
        }
    </style>

    <div class="page-header-breadcrumb mb-4">
        <h1 class="text-xl font-semibold">Menu Items</h1>
    </div>

    @unless($editFormHasErrors || ($errors->any() && $submittedForm === 'menu-create'))
        @include('restaurant.partials.alerts')
    @endunless

    <section class="box" aria-labelledby="menu-create-heading">
        <div class="box-header">
            <h2 class="box-title" id="menu-create-heading">Add Menu Item</h2>
        </div>
        <div class="box-body">
            @if($categories->isEmpty())
                <p class="mb-3 text-textmuted">A category is required before you can add a menu item.</p>
            @endif

            @include('restaurant.partials.menu-item-form', ['item' => null])
        </div>
    </section>

    <section class="box" aria-label="Menu item list">
        <div class="box-header">
            <form method="GET" action="{{ route('restaurant.menu') }}" class="flex flex-wrap items-center gap-2">
                <div>
                    <label for="menu-search" class="sr-only">Search menu items</label>
                    <input id="menu-search" type="search" name="search" value="{{ request('search') }}"
                        placeholder="Search menu items" class="form-control">
                </div>
                <button type="submit" class="ti-btn ti-btn-secondary">Search</button>
                @if(request()->filled('search'))
                    <a href="{{ route('restaurant.menu') }}" class="ti-btn ti-btn-light">Clear search</a>
                @endif
            </form>
        </div>
        <div class="box-body">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            <th scope="col">Category</th>
                            <th scope="col">Price</th>
                            <th scope="col">Availability</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="menu-image-frame" aria-hidden="true">
                                            @if($item->image_url)
                                                <img src="{{ $item->image_url }}" alt="" loading="lazy" width="48" height="48">
                                            @else
                                                <i class="ri-image-line text-xl"></i>
                                            @endif
                                        </span>
                                        <div class="menu-item-copy">
                                            <span class="font-semibold">{{ $item->name }}</span>
                                            @if($item->description)
                                                <p class="text-sm text-textmuted">{{ $item->description }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $item->category->category_name }}</td>
                                <td class="whitespace-nowrap">₱{{ number_format($item->price, 2) }}</td>
                                <td>
                                    <span @class(['badge', 'bg-success/10 text-success' => $item->is_available, 'bg-light text-textmuted' => !$item->is_available])>
                                        {{ $item->is_available ? 'Available' : 'Unavailable' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" class="ti-btn ti-btn-primary"
                                            data-menu-dialog-open="menu-edit-dialog-{{ $item->id }}"
                                            aria-label="Edit {{ $item->name }}" aria-haspopup="dialog">Edit</button>

                                        <form method="POST" action="{{ route('restaurant.menu.toggle', $item) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="ti-btn ti-btn-secondary whitespace-nowrap"
                                                aria-label="Mark {{ $item->name }} {{ $item->is_available ? 'unavailable' : 'available' }}">
                                                {{ $item->is_available ? 'Mark unavailable' : 'Mark available' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-textmuted">
                                    {{ request()->filled('search') ? 'No menu items match your search.' : 'No menu items yet.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($items->hasPages())
                <div class="mt-3">{{ $items->links() }}</div>
            @endif
        </div>
    </section>

    @foreach($items as $item)
        <dialog id="menu-edit-dialog-{{ $item->id }}" class="menu-edit-dialog"
            aria-labelledby="menu-edit-heading-{{ $item->id }}"
            @if($editFormHasErrors && $submittedForm === 'menu-edit-'.$item->id) data-menu-dialog-resume @endif>
            <div class="box">
                <div class="box-header flex items-center justify-between gap-3">
                    <h2 class="box-title" id="menu-edit-heading-{{ $item->id }}">Edit {{ $item->name }}</h2>
                    <button type="button" class="ti-btn ti-btn-light" data-menu-dialog-close aria-label="Close edit menu item">
                        Close
                    </button>
                </div>
                <div class="box-body">
                    @include('restaurant.partials.menu-item-form', ['item' => $item])
                </div>
            </div>
        </dialog>
    @endforeach

    <script>
        document.querySelectorAll('[data-menu-dialog-open]').forEach((button) => {
            const dialog = document.getElementById(button.dataset.menuDialogOpen);
            button.addEventListener('click', () => dialog.showModal());
        });

        document.querySelectorAll('[data-menu-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => button.closest('dialog').close());
        });

        document.querySelectorAll('[data-menu-image-input]').forEach((input) => {
            const form = input.form;
            const preview = form.querySelector('[data-menu-image-preview]');
            const placeholder = form.querySelector('[data-menu-image-placeholder]');
            const savedSource = preview.getAttribute('src');
            let objectUrl;

            const updatePreview = (file) => {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                }

                objectUrl = file?.type.startsWith('image/') ? URL.createObjectURL(file) : null;
                const source = objectUrl || savedSource;

                if (source) {
                    preview.src = source;
                } else {
                    preview.removeAttribute('src');
                }

                preview.hidden = !source;
                placeholder.hidden = Boolean(source);
            };

            input.addEventListener('change', () => updatePreview(input.files[0]));
            form.closest('dialog')?.addEventListener('close', () => {
                form.reset();
                updatePreview(null);
            });
        });

        document.querySelector('[data-menu-dialog-resume]')?.showModal();
    </script>
@endsection
