@php
    $folder = session('folder_name');
@endphp
@extends($folder . '.admin.Layout.masterlayout')
@section('page_title')
    {{ config('app.name') }} - Member ID Settings
@endsection
@section('title')
    Member ID Settings
@endsection

@section('form-content')
    <form id="memberidsettingsform">
        @csrf
        <div class="form-group">
            <div class="form-row">
                <input type="hidden" name="user_id" class="form-control" value="{{ session('user_id') }}"
                    required />
                <input type="hidden" name="company_id" class="form-control" value="{{ session('company_id') }}"
                    required />
                <input type="hidden" name="token" class="form-control" value="{{ session('api_token') }}"
                    required />
                <div class="col-sm-6 mb-2">
                    <label class="form-label" for="prefix">Prefix:</label><span style="color:red;"> *</span>
                    <input type="text" class="form-control" name="prefix" id="prefix" maxlength="10"
                        placeholder="e.g. SNM_" required />
                    <small class="text-muted">1-10 characters: letters, numbers, _ or -</small>
                    <span class="error-msg" id="error-prefix" style="color: red"></span>
                </div>
                <div class="col-sm-6 mb-2">
                    <label class="form-label" for="next_number">Next Number:</label><span style="color:red;">
                        *</span>
                    <input type="number" class="form-control" name="next_number" id="next_number" min="1"
                        placeholder="e.g. 1" required />
                    <span class="error-msg" id="error-next_number" style="color: red"></span>
                </div>
                <div class="col-sm-6 mb-2">
                    <label class="form-label" for="digits">Digits:</label><span style="color:red;"> *</span>
                    <input type="number" class="form-control" name="digits" id="digits" min="1" max="6"
                        placeholder="e.g. 2" required />
                    <small class="text-muted">1-6. Number of digits after the prefix (2 &rarr; 01, 02 ... 99, 100)</small>
                    <span class="error-msg" id="error-digits" style="color: red"></span>
                </div>
                <div class="col-sm-6 mb-2">
                    <label class="form-label" for="next_id">Next Member ID:</label>
                    <input type="text" class="form-control" id="next_id" readonly />
                </div>
                <div class="col-sm-12 mb-2">
                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="enabled" value="1" checked>
                        <label class="custom-control-label" for="enabled">Member ID auto-assign enabled</label>
                    </div>
                    <small class="text-muted">When off, new persons get no member ID and the counter is not used up.</small>
                </div>
                <div class="col-sm-12">
                    <button type="submit" data-toggle="tooltip" data-placement="bottom"
                        data-original-title="Update" class="btn btn-primary float-right my-0">Save</button>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('ajax')
    <script>
        $('document').ready(function() {
            loaderhide();

            // live preview of next member id
            function updatePreview() {
                var prefix = $('#prefix').val() || '';
                var next = parseInt($('#next_number').val()) || 0;
                var digits = parseInt($('#digits').val()) || 1;
                $('#next_id').val(next > 0 ? prefix + String(next).padStart(digits, '0') : '');
            }
            $('#prefix, #next_number, #digits').on('input', updatePreview);

            // load current settings
            function loaddata() {
                loadershow();
                $.ajax({
                    type: 'GET',
                    url: "{{ route('memberidsettings.show') }}",
                    data: {
                        token: "{{ session()->get('api_token') }}",
                        company_id: "{{ session()->get('company_id') }}",
                        user_id: "{{ session()->get('user_id') }}"
                    },
                    success: function(response) {
                        if (response.status == 200 && response.data) {
                            $('#prefix').val(response.data.prefix);
                            $('#next_number').val(response.data.next_number);
                            $('#digits').val(response.data.digits);
                            $('#next_id').val(response.data.next_id);
                            $('#enabled').prop('checked', !!response.data.enabled);
                        } else {
                            Toast.fire({
                                icon: "error",
                                title: response.message || 'Something went wrong!'
                            });
                        }
                        loaderhide();
                    },
                    error: function(xhr) {
                        loaderhide();
                        handleAjaxError(xhr);
                    }
                });
            }
            loaddata();

            // submit form
            $('#memberidsettingsform').submit(function(event) {
                event.preventDefault();
                loadershow();
                $('.error-msg').text('');
                var formdata = $(this).serialize() + '&enabled=' + ($('#enabled').is(':checked') ? 1 : 0);
                ajaxRequest('PUT', "{{ route('memberidsettings.update') }}", formdata)
                    .done(function(response) {
                        if (response.status == 200 && response.data) {
                            $('#next_id').val(response.data.next_id);
                            loaderhide();
                            Toast.fire({
                                icon: "success",
                                title: 'Member ID settings saved!'
                            });
                        } else {
                            loaderhide();
                            Toast.fire({
                                icon: "error",
                                title: response.message || 'Something went wrong!'
                            });
                        }
                    })
                    .fail(function(xhr) {
                        loaderhide();
                        var msg = xhr.responseJSON && xhr.responseJSON.message ?
                            xhr.responseJSON.message : 'Something went wrong!';
                        Toast.fire({
                            icon: "error",
                            title: msg
                        });
                        handleAjaxError(xhr);
                    });
            });
        });
    </script>
@endpush
