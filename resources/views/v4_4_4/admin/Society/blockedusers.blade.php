@php
    $folder = session('folder_name');
@endphp
@extends($folder . '.admin.Layout.mastertable')

@section('page_title')
    {{ config('app.name') }} - Blocked Users
@endsection
@section('table_title')
    Blocked Users
@endsection

@section('table-content')
    <table id="data" class="table table-bordered display w-100 table-striped">
        <thead>
            <tr>
                <th>Photo</th>
                <th>Name</th>
                <th>User ID</th>
                <th>Family Person ID</th>
                <th>Blocked On</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody id="tabledata">
        </tbody>
    </table>
@endsection

@push('ajax')
    <script>
        $('document').ready(function() {
            loaderhide();
            var table = '';

            loaddata();

            function loaddata() {
                table = $('#data').DataTable({
                    language: {
                        lengthMenu: '_MENU_ &nbsp;Entries per page'
                    },
                    destroy: true,
                    responsive: true,
                    processing: true,
                    ajax: {
                        type: "GET",
                        url: "{{ route('block.index') }}",
                        data: function(d) {
                            d.user_id = "{{ session()->get('user_id') }}";
                            d.company_id = "{{ session()->get('company_id') }}";
                            d.token = "{{ session()->get('api_token') }}";
                        },
                        dataSrc: function(json) {
                            if (json.status == 200 && json.blocked && json.blocked.length) {
                                return json.blocked;
                            }
                            if (table && json.message) {
                                table.settings()[0].oLanguage.sEmptyTable = json.message;
                            }
                            return [];
                        },
                        complete: function() {
                            loaderhide();
                        },
                        error: function(xhr) {
                            if (table) {
                                table.settings()[0].oLanguage.sEmptyTable =
                                    'Error loading data';
                            }
                        }
                    },
                    order: [
                        [4, 'desc']
                    ],
                    columns: [{
                            data: 'photo',
                            name: 'photo',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                return row.photo ?
                                    `<img src="{{ url('uploads') }}/${row.photo}" class="rounded-circle" width="36" height="36" style="object-fit:cover;">` :
                                    '<i class="ri-user-3-line" style="font-size:24px;"></i>';
                            }
                        },
                        {
                            data: 'name',
                            name: 'name',
                            defaultContent: '-'
                        },
                        {
                            data: 'user_id',
                            name: 'user_id'
                        },
                        {
                            data: 'family_person_id',
                            name: 'family_person_id',
                            defaultContent: '-'
                        },
                        {
                            data: 'blocked_at',
                            name: 'blocked_at',
                            defaultContent: '-'
                        },
                        {
                            data: null,
                            name: 'action',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                return `<button type="button" data-userid="${row.user_id}"
                                    class="unblock-btn btn btn-success btn-rounded btn-sm my-0">Unblock</button>`;
                            }
                        }
                    ],
                    pagingType: "full_numbers",
                    drawCallback: function(settings) {
                        $('[data-toggle="tooltip"]').tooltip({
                            boundary: 'window',
                            offset: '0, 10'
                        });
                    }
                });
            }

            $(document).on('click', '.unblock-btn', function() {
                var targetUserId = $(this).data('userid');
                let unblockUrl = "{{ route('block.destroy', '__uid__') }}".replace('__uid__',
                    targetUserId);
                showConfirmationDialog(
                    'Are you sure?',
                    'to unblock this user?',
                    'Yes, unblock',
                    'No, cancel',
                    'question',
                    () => {
                        loadershow();
                        ajaxRequest('DELETE', unblockUrl, {
                            token: "{{ session()->get('api_token') }}",
                            company_id: "{{ session()->get('company_id') }}",
                            user_id: "{{ session()->get('user_id') }}",
                        }).done(function(response) {
                            loaderhide();
                            if (response.status == 200) {
                                Toast.fire({
                                    icon: "success",
                                    title: response.message || 'User unblocked'
                                });
                                table.ajax.reload(null, false);
                            } else {
                                Toast.fire({
                                    icon: "error",
                                    title: response.message || 'something went wrong!'
                                });
                            }
                        }).fail(function(xhr) {
                            loaderhide();
                            handleAjaxError(xhr);
                        });
                    }
                );
            });
        });
    </script>
@endpush
