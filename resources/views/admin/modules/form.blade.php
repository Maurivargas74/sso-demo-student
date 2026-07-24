@extends('layouts.app')

@section('title', $module['title'])

@section('content')
    <div class="app-card p-4 p-lg-5 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3">
            <div>
                <span class="badge rounded-pill badge-soft px-3 py-2 mb-3">{{ $module['title'] }}</span>
                <h1 class="h3 fw-bold section-title mb-2">{{ $record ? 'Edit record' : 'Create record' }}</h1>
                <p class="text-app-muted mb-0">{{ $module['description'] }}</p>
            </div>
            <a href="{{ route('admin.'.$module['key'].'.index') }}" class="btn btn-outline-dark">Back to list</a>
        </div>
    </div>

    <div class="app-card p-4 p-lg-5">
        <form method="POST" action="{{ $formState['action'] }}" class="row g-4">
            @csrf
            @if ($formState['method'] !== 'POST')
                @method($formState['method'])
            @endif

            @foreach ($formState['fields'] as $field)
                <div class="col-12 @if ($field['type'] === 'multiselect') col-lg-6 @endif">
                    <label for="{{ $field['name'] }}" class="form-label fw-semibold">{{ $field['label'] }}</label>

                    @if ($field['type'] === 'textarea')
                        <textarea class="form-control @error($field['name']) is-invalid @enderror" id="{{ $field['name'] }}" name="{{ $field['name'] }}" rows="5">{{ old($field['name'], $field['value']) }}</textarea>
                    @elseif ($field['type'] === 'checkbox')
                        <div class="form-check form-switch">
                            <input class="form-check-input @error($field['name']) is-invalid @enderror" type="checkbox" id="{{ $field['name'] }}" name="{{ $field['name'] }}" value="1" @checked(old($field['name'], $field['value']))>
                        </div>
                    @elseif ($field['type'] === 'select')
                        <select class="form-select @error($field['name']) is-invalid @enderror" id="{{ $field['name'] }}" name="{{ $field['name'] }}">
                            <option value="">Select one</option>
                            @foreach (value($field['options']) as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected(old($field['name'], $field['value']) == $optionValue)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    @elseif ($field['type'] === 'multiselect')
                        <select class="form-select @error($field['name']) is-invalid @enderror" id="{{ $field['name'] }}" name="{{ $field['name'] }}[]" multiple>
                            @foreach (value($field['options']) as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected(in_array((string) $optionValue, array_map('strval', old($field['name'], $field['value']))))>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                    @else
                        <input class="form-control @error($field['name']) is-invalid @enderror" type="{{ $field['type'] }}" id="{{ $field['name'] }}" name="{{ $field['name'] }}" value="{{ old($field['name'], $field['value']) }}">
                    @endif

                    @if (! empty($field['help']))
                        <div class="form-text">{{ $field['help'] }}</div>
                    @endif

                    @error($field['name'])
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            @endforeach

            <div class="col-12 d-flex justify-content-end gap-2">
                <a href="{{ route('admin.'.$module['key'].'.index') }}" class="btn btn-outline-dark">Cancel</a>
                <button type="submit" class="btn btn-dark">Save</button>
            </div>
        </form>
    </div>

    @if (! empty($formState['permissionsByTeam']))
        @push('scripts')
            <script>
                (function () {
                    var teamSelect = document.getElementById('permission_team_id');
                    var permissionSelect = document.getElementById('permission_ids');
                    var permissionsByTeam = @json($formState['permissionsByTeam']);

                    if (!teamSelect || !permissionSelect) return;

                    teamSelect.addEventListener('change', function () {
                        var teamId = this.value;
                        var permissionIds = permissionsByTeam[teamId] || [];

                        for (var i = 0; i < permissionSelect.options.length; i++) {
                            permissionSelect.options[i].selected = false;
                        }

                        for (var j = 0; j < permissionSelect.options.length; j++) {
                            if (permissionIds.indexOf(Number(permissionSelect.options[j].value)) !== -1) {
                                permissionSelect.options[j].selected = true;
                            }
                        }
                    });
                })();
            </script>
        @endpush
    @endif
@endsection