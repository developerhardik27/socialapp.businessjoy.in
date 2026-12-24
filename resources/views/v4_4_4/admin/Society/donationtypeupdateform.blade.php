@php
    $folder = session('folder_name');
@endphp
@extends($folder . '.admin.Layout.masterlayout')
@section('page_title')
    {{ config('app.name') }} - Update Donation Type
@endsection
@section('title')
    Update Donation Type
@endsection

@section('form-content')
    <form id="donationtypeupdateform">
        @csrf
        <div class="form-group">
            <div class="form-row">
                <input type="hidden" name="user_id" value="{{ session('user_id') }}" />
                <input type="hidden" name="company_id" value="{{ session('company_id') }}" />
                <input type="hidden" name="token" value="{{ session('api_token') }}" />
                <div class="col-sm-6 mb-2">
                    <label class="form-label" for="name">Donation Type Name:</label><span
                        style="color:red;"> *</span>
                    <input type="text" class="form-control" name="name" id="name"
                        placeholder="Enter Donation Type Name" required />
                    <span class="error-msg" id="error-name" style="color: red"></span>
                </div>
                <div class="col-sm-6 mb-2">
                    <label class="form-label" for="category">Category:</label>
                    <select class="form-control" name="category" id="category">
                        <option value="regular" selected>Regular data shree</option>
                        <option value="jamanvar">Bhojan data shree</option>
                    </select>
                    <span class="error-msg" id="error-category" style="color: red"></span>
                </div>
                <div class="col-sm-12">
                    <button type="reset" id="resetbtn" data-toggle="tooltip" data-placement="bottom"
                        data-original-title="Cancel" class="btn iq-bg-danger float-right">Cancel</button>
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
            var edit_id = @json($edit_id);

            // redirect on donation type page
            $('#resetbtn').on('click', function() {
                loadershow();
                window.location.href = "{{ route('admin.societydonationtype') }}";
            });

            // load old data
            function loaddata() {
                loadershow();
                let donationTypeEditUrl = "{{ route('donestiontype.edit', '__editId__') }}".replace(
                    '__editId__', edit_id);
                $.ajax({
                    type: 'GET',
                    url: donationTypeEditUrl,
                    data: {
                        token: "{{ session()->get('api_token') }}",
                        company_id: "{{ session()->get('company_id') }}",
                        user_id: "{{ session()->get('user_id') }}"
                    },
                    success: function(response) {
                        if (response.status == 200 && (response.data || response.donestiontype)) {
                            var data = response.data || response.donestiontype;
                            $('#name').val(data.name);
                            $('#category').val(data.category || 'regular');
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

            //submit form
            $('#donationtypeupdateform').submit(function(event) {
                event.preventDefault();
                loadershow();
                $('.error-msg').text('');
                let donationTypeUpdateUrl = "{{ route('donestiontype.update', '__editId__') }}".replace(
                    '__editId__', edit_id);
                ajaxRequest('PUT', donationTypeUpdateUrl, $(this).serialize())
                    .done(function(response) {
                        if (response.status == 200) {
                            loaderhide();
                            Toast.fire({
                                icon: "success",
                                title: response.message || 'Donation type updated successfully!'
                            });
                            window.location = "{{ route('admin.societydonationtype') }}";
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
                        handleAjaxError(xhr);
                    });
            });
        });
    </script>
@endpush
