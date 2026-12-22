@php
    $folder = session('folder_name');
@endphp
@extends($folder . '.admin.Layout.mastertable')

@section('page_title')
    {{ config('app.name') }} - Reports
@endsection
@section('table_title')
    Reports
@endsection

@section('advancefilter')
    <div class="col-sm-12 text-right">
        <button class="btn btn-sm btn-primary m-0 mr-3" data-toggle="tooltip" data-placement="bottom"
            data-original-title="Filters" onclick="showOffCannvas()">
            <i class="ri-filter-line"></i>
        </button>
    </div>
@endsection

@section('sidebar-filters')
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h6>Reports</h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-12 mb-1">
                        <label for="filter_status" class="form-label mt-1">Status</label>
                        <select class="filter form-control w-100 m-2" id="filter_status">
                            <option value="pending" selected>Pending</option>
                            <option value="resolved">Resolved</option>
                            <option value="">All</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('table-content')
    <table id="data" class="table table-bordered display w-100 table-striped">
        <thead>
            <tr>
                <th>Type</th>
                <th>Item</th>
                <th>Content</th>
                <th>Author</th>
                <th>Reports</th>
                <th>Reasons</th>
                <th>Latest</th>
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
                        url: "{{ route('report.index') }}",
                        data: function(d) {
                            d.user_id = "{{ session()->get('user_id') }}";
                            d.company_id = "{{ session()->get('company_id') }}";
                            d.token = "{{ session()->get('api_token') }}";
                            d.status = $('#filter_status').val();
                        },
                        dataSrc: function(json) {
                            if (json.status == 200 && json.reports && json.reports.length) {
                                return json.reports;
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
                        [6, 'desc']
                    ],
                    columns: [{
                            data: 'type',
                            name: 'type'
                        },
                        {
                            data: null,
                            name: 'item',
                            orderable: false,
                            render: function(data, type, row) {
                                var label = '#' + row.item_id;
                                if (row.type == 'comment' && row.parent_type) {
                                    label += ' <small class="text-muted">(' + row.parent_type +
                                        ' #' + row.parent_id + ')</small>';
                                }
                                return label;
                            }
                        },
                        {
                            data: 'text',
                            name: 'text',
                            orderable: false,
                            render: function(data, type, row) {
                                var text = row.text || '-';
                                return text.length > 60 ? text.substring(0, 60) + '...' : text;
                            }
                        },
                        {
                            data: 'author',
                            name: 'author',
                            orderable: false,
                            defaultContent: '-'
                        },
                        {
                            data: 'report_count',
                            name: 'report_count',
                            defaultContent: '0'
                        },
                        {
                            data: 'reasons',
                            name: 'reasons',
                            orderable: false,
                            render: function(data, type, row) {
                                return (row.reasons || []).join(', ') || '-';
                            }
                        },
                        {
                            data: 'latest_report_at',
                            name: 'latest_report_at',
                            defaultContent: '-'
                        },
                        {
                            data: null,
                            name: 'action',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                return `<button type="button" data-type="${row.type}" data-itemid="${row.item_id}"
                                        data-parenttype="${row.parent_type || ''}"
                                        class="resolve-delete-btn btn btn-danger btn-rounded btn-sm my-0">Delete</button>
                                    <button type="button" data-type="${row.type}" data-itemid="${row.item_id}"
                                        data-parenttype="${row.parent_type || ''}"
                                        class="resolve-keep-btn btn btn-success btn-rounded btn-sm my-0">Keep</button>`;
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

            function resolveReport(btn, action) {
                var type = btn.data('type');
                var itemId = btn.data('itemid');
                var parentType = btn.data('parenttype') || '';
                let resolveUrl = "{{ route('report.resolve', ['__type__', '__item__']) }}"
                    .replace('__type__', type)
                    .replace('__item__', itemId);
                loadershow();
                ajaxRequest('PUT', resolveUrl, {
                    token: "{{ session()->get('api_token') }}",
                    company_id: "{{ session()->get('company_id') }}",
                    user_id: "{{ session()->get('user_id') }}",
                    action: action,
                    parent_type: parentType
                }).done(function(response) {
                    loaderhide();
                    if (response.status == 200) {
                        Toast.fire({
                            icon: "success",
                            title: response.message || 'Done'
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

            $(document).on('click', '.resolve-delete-btn', function() {
                var btn = $(this);
                showConfirmationDialog(
                    'Are you sure?',
                    'to delete this content and close its reports?',
                    'Yes, delete',
                    'No, cancel',
                    'question',
                    () => {
                        resolveReport(btn, 'delete');
                    }
                );
            });

            $(document).on('click', '.resolve-keep-btn', function() {
                var btn = $(this);
                showConfirmationDialog(
                    'Are you sure?',
                    'to keep this content and close its reports?',
                    'Yes, keep',
                    'No, cancel',
                    'question',
                    () => {
                        resolveReport(btn, 'keep');
                    }
                );
            });

            // apply filters
            $('.applyfilters').on('click', function() {
                table.ajax.reload(null, false);
                hideOffCanvass();
            });

            // remove all filters
            $('.removefilters').on('click', function() {
                $('#filter_status').val('pending');
                table.ajax.reload(null, false);
                hideOffCanvass();
            });
        });
    </script>
@endpush
