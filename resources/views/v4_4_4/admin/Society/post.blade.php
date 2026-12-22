@php
    $folder = session('folder_name');
@endphp
@extends($folder . '.admin.Layout.mastertable')

@section('page_title')
    {{ config('app.name') }} - Post
@endsection
@section('table_title')
    Post
@endsection

@section('style')
    <style>
        .ui-widget-header {
            background: #1518b117 !important;
            border: 1px solid #e1ded9 !important;
        }

        .btn-info {
            background-color: #253566 !important;
            border-color: #253566 !important;
            color: white;
        }

        .btn-info:hover {
            background-color: #39519b !important;
            color: rgb(255, 255, 255);
        }

        .post-text-cell {
            max-width: 250px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: inline-block;
            vertical-align: middle;
        }

        .comment-item {
            border: 1px solid #e1ded9;
            border-radius: 5px;
            padding: 8px 10px;
            margin-bottom: 8px;
        }
    </style>
@endsection
@if (session('user_permissions.societymodule.post.add') == '1')
    @section('addnew')
        {{ route('admin.addsocietypost') }}
    @endsection
    @section('addnewbutton')
        <button type="button" data-toggle="tooltip" data-placement="bottom" data-original-title="Add New Post"
            class="btn btn-sm btn-primary">
            <span class="">+ Add New</span>
        </button>
    @endsection
@endif
@section('table-content')
    <table id="data" class="table table-bordered display w-100 table-striped">
        <thead>
            <tr>
                <th>Id</th>
                <th>Title</th>
                <th>Text</th>
                <th>Posted By</th>
                <th>Likes</th>
                <th>Comments</th>
                <th>View</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody id="tabledata">

        </tbody>
    </table>

    <!-- Comments & Likes Modal -->
    <div class="modal fade" id="commentsModal" tabindex="-1" role="dialog" aria-labelledby="commentsModalTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="commentsModalTitle"><b>Post Comments</b></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center mb-3">
                        <button type="button" id="likeToggleBtn" class="btn btn-sm btn-outline-primary mr-2">
                            <i class="ri-thumb-up-line"></i> Like
                        </button>
                        <span id="likeCount" class="text-muted"></span>
                    </div>
                    <div id="commentsList"></div>
                        <hr>
                        <form id="commentaddform">
                            <div class="form-group mb-2">
                                <label for="comment_person">Comment As (Family Person):</label>
                                <select id="comment_person" class="form-control form-control-sm">
                                    <option value="" selected>Select Person (Optional)</option>
                                </select>
                            </div>
                            <div class="form-group mb-2">
                                <label for="comment_text">Comment:</label>
                                <textarea id="comment_text" class="form-control form-control-sm" rows="2"
                                    placeholder="Write a comment..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary">Add Comment</button>
                        </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Report Modal -->
    <div class="modal fade" id="reportModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><b>Report <span id="reportTypeLabel"></span></b></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="reportform">
                        <input type="hidden" id="report_type">
                        <input type="hidden" id="report_item_id">
                        <input type="hidden" id="report_parent_type">
                        <div class="form-group">
                            <label for="report_reason">Reason:</label>
                            <input type="text" id="report_reason" class="form-control"
                                placeholder="e.g. spam, abuse, inappropriate" required>
                        </div>
                        <div class="form-group mb-2">
                            <label for="report_details">Details (optional):</label>
                            <textarea id="report_details" class="form-control" rows="3"></textarea>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary">Submit Report</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection


@push('ajax')
    <script>
        $('document').ready(function() {
            loaderhide();
            var global_response = '';
            var current_post_id = '';
            var personsLoaded = false;
            let table = '';

            function loadpersons() {
                if (personsLoaded) {
                    return;
                }
                $.ajax({
                    type: 'GET',
                    url: "{{ route('persons') }}",
                    data: {
                        token: "{{ session()->get('api_token') }}",
                        company_id: "{{ session()->get('company_id') }}",
                        user_id: "{{ session()->get('user_id') }}"
                    },
                    success: function(response) {
                        if (response.status == 200 && response.data) {
                            $.each(response.data, function(key, person) {
                                $('#comment_person').append(
                                    `<option value="${person.id}">${person.full_name || person.first_name || ''} (${person.id})</option>`
                                );
                            });
                            personsLoaded = true;
                        }
                    }
                });
            }
            loadpersons();

            // load post data in table 
            function loaddata() {
                loadershow();
                table = $('#data').DataTable({
                    language: {
                        lengthMenu: '_MENU_ &nbsp;Entries per page'
                    },
                    destroy: true,
                    responsive: true,
                    processing: true,
                    serverSide: true,
                    ajax: {
                        type: "GET",
                        url: "{{ route('post.index') }}",
                        data: function(d) {
                            d.user_id = "{{ session()->get('user_id') }}";
                            d.company_id = "{{ session()->get('company_id') }}";
                            d.token = "{{ session()->get('api_token') }}";
                        },
                        dataSrc: function(json) {
                            if (json.status == 200 && json.data && json.data.length) {
                                global_response = json;
                                return json.data;
                            }

                            global_response = '';
                            // show api message (no data / unauthorized) inside the table instead of error toast
                            if (table && json.message) {
                                table.settings()[0].oLanguage.sEmptyTable = json.message;
                            }
                            return [];
                        },
                        complete: function() {
                            loaderhide();
                        },
                        error: function(xhr) {
                            global_response = '';
                            if (table) {
                                table.settings()[0].oLanguage.sEmptyTable =
                                    'Error loading data';
                            }
                        }
                    },
                    order: [
                        [0, 'desc']
                    ],
                    columns: [{
                            data: 'id',
                            name: 'id',
                            orderable: true,
                            searchable: true,
                            defaultContent: '-'
                        },
                        {
                            data: 'title',
                            name: 'title',
                            orderable: true,
                            searchable: true,
                            defaultContent: '-'
                        },
                        {
                            data: 'text',
                            name: 'text',
                            orderable: true,
                            searchable: true,
                            defaultContent: '-',
                            render: function(data, type, row) {
                                var text = row.text || '-';
                                return `<span class="post-text-cell" title="${text}">${text}</span>`;
                            }
                        },
                        {
                            data: 'family_person_name',
                            name: 'family_person_name',
                            orderable: true,
                            searchable: true,
                            defaultContent: '-'
                        },
                        {
                            data: 'total_likes',
                            name: 'total_likes',
                            orderable: false,
                            searchable: false,
                            defaultContent: '0'
                        },
                        {
                            data: null,
                            name: 'comments',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                return `<button type="button" data-postid="${row.id}"
                                    class="comments-btn btn btn-info btn-rounded btn-sm my-0">
                                    ${row.total_comments || 0} <i class="ri-chat-3-line"></i>
                                </button>`;
                            }
                        },
                        {
                            data: 'id',
                            name: 'id',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                var actions = '-';
                                @if (session('user_permissions.societymodule.post.view') == '1')
                                    actions = ` 
                                        <span data-toggle="tooltip" data-placement="bottom" data-original-title="View Details">
                                            <button type="button"  data-view = '${row.id}' data-toggle="modal" data-target="#exampleModalScrollable" class="view-btn btn btn-info btn-rounded btn-sm my-0">
                                                <i class="ri-indent-decrease"></i>
                                            </button>
                                        </span>
                                    `;
                                @endif

                                return actions;
                            }
                        },
                        {
                            data: 'id',
                            name: 'id',
                            orderable: false,
                            searchable: false,
                            render: function(data, type, row) {
                                let actionBtns = '';
                                @if (session('user_permissions.societymodule.post.edit') == '1')
                                    actionBtns += `
                                        <span data-toggle="tooltip" data-placement="bottom" data-original-title="Edit">
                                            <button type="button" data-id='${row.id}' class="edit-btn btn btn-success btn-rounded btn-sm my-0">
                                                <i class="ri-edit-fill"></i>
                                            </button>
                                        </span>
                                    `;
                                @endif
                                @if (session('user_permissions.societymodule.post.delete') == '1')
                                    actionBtns += `
                                        <span>
                                            <button data-toggle="tooltip" data-placement="bottom" data-original-title="Delete" type="button" data-id= '${row.id}' class=" del-btn btn btn-danger btn-rounded btn-sm my-0">
                                                <i  class="ri-delete-bin-fill"></i>
                                            </button>
                                        </span>
                                    `;
                                @endif
                                actionBtns += `
                                    <span data-toggle="tooltip" data-placement="bottom" data-original-title="Report">
                                        <button type="button" data-type="post" data-itemid="${row.id}" class="report-btn btn btn-warning btn-rounded btn-sm my-0">
                                            <i class="ri-flag-line"></i>
                                        </button>
                                    </span>
                                `;
                                if (row.created_by && row.created_by != {{ session('user_id') ?? 0 }}) {
                                    actionBtns += `
                                        <span data-toggle="tooltip" data-placement="bottom" data-original-title="Block User">
                                            <button type="button" data-userid="${row.created_by}" class="block-user-btn btn btn-dark btn-rounded btn-sm my-0">
                                                <i class="ri-user-unfollow-line"></i>
                                            </button>
                                        </span>
                                    `;
                                }

                                return actionBtns || '-';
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

            //call function for loaddata
            loaddata();

            function getPost(postId) {
                var found = null;
                $.each(global_response.data || [], function(key, post) {
                    if (post.id == postId) {
                        found = post;
                    }
                });
                return found;
            }

            // redirect to edit page
            $(document).on("click", ".edit-btn", function() {
                loadershow();
                var editid = $(this).data('id');
                let editUrl = "{{ route('admin.editsocietypost', '__editId__') }}".replace('__editId__',
                    editid);
                window.location.href = editUrl;
            });

            // delete post             
            $(document).on("click", ".del-btn", function() {
                var deleteid = $(this).data('id');
                let postDeleteUrl = "{{ route('post.destroy', '__deleteId__') }}".replace(
                    '__deleteId__', deleteid);
                var row = this;
                showConfirmationDialog(
                    'Are you sure?',
                    'to delete this record ?',
                    'Yes, delete',
                    'No, cancel',
                    'question',
                    () => {
                        loadershow();
                        ajaxRequest('PUT', postDeleteUrl, {
                            token: "{{ session()->get('api_token') }}",
                            company_id: "{{ session()->get('company_id') }}",
                            user_id: "{{ session()->get('user_id') }}",
                        }).done(function(response) {
                            if (response.status == 200) {
                                Toast.fire({
                                    icon: "success",
                                    title: "succesfully deleted"
                                });
                                table.draw();
                            } else if (response.status == 500) {
                                Toast.fire({
                                    icon: "error",
                                    title: response.message
                                });
                            } else {
                                Toast.fire({
                                    icon: "error",
                                    title: "something went wrong!"
                                });
                            }
                            loaderhide();
                        }).fail(function(xhr) {
                            loaderhide();
                            handleAjaxError(xhr);
                        });
                    }
                );
            });

            // normalize media field (string / json string / array / double-encoded) into array of paths
            function toMediaList(value) {
                var list = [];
                function addItem(item, depth) {
                    if (!item || depth > 4) {
                        return;
                    }
                    if (typeof item === 'string') {
                        var t = $.trim(item);
                        t = t.replace(/&quot;/g, '"').replace(/&#34;|&#x22;/gi, '"')
                            .replace(/&#39;|&#x27;/gi, "'").replace(/&amp;/g, '&');
                        if (t.charAt(0) === '[' || t.charAt(0) === '"') {
                            try {
                                addItem(JSON.parse(t), depth + 1);
                                return;
                            } catch (e) {}
                        }
                        list.push(t.replace(/\\\//g, '/'));
                    } else if ($.isArray(item)) {
                        $.each(item, function(i, p) {
                            addItem(p, depth + 1);
                        });
                    } else {
                        list.push(String(item));
                    }
                }
                addItem(value, 0);
                return list;
            }

            // build usable url from stored path (collapse duplicate slashes)
            function mediaUrl(path) {
                path = String(path);
                if (/^https?:\/\//i.test(path)) {
                    return path;
                }
                return "{{ asset('') }}" + path.replace(/\/+/g, '/').replace(/^\//, '');
            }

            // view post data in pop-up
            $(document).on("click", ".view-btn", function() {
                $('#details').html('');
                var data = $(this).data('view');
                var post = getPost(data);
                if (post) {
                    var imageLinks = '-';
                    var videoLinks = '-';
                    var images = toMediaList(post.images);
                    var videos = toMediaList(post.videos);
                    if (images.length) {
                        imageLinks = images.map(function(img, i) {
                            return `<a href="${mediaUrl(img)}" target="_blank">
                                    <img src="${mediaUrl(img)}" style="max-width:120px;max-height:120px;border-radius:5px;margin:3px;border:1px solid #ddd;" alt="Image ${i+1}">
                                </a>`;
                        }).join(' ');
                    }
                    if (videos.length) {
                        videoLinks = videos.map(function(vid, i) {
                            return `<div class="mb-2"><video src="${mediaUrl(vid)}" controls style="max-width:100%;max-height:200px;"></video><br>
                                    <a href="${mediaUrl(vid)}" target="_blank">Open Video ${i+1}</a></div>`;
                        }).join(' ');
                    }

                    var fields = {
                        'Title': post.title || '-',
                        'Text': post.text || '-',
                        'Posted By': post.family_person_name || '-',
                        'Total Likes': post.total_likes || 0,
                        'Total Comments': post.total_comments || 0,
                        'Images': imageLinks,
                        'Videos': videoLinks,
                        'Created On': (post.created_at || '-').split('T')[0]
                    };
                    $.each(fields, function(label, value) {
                        $('#details').append(
                            `<tr><th>${label}</th><td>${value}</td></tr>`);
                    });
                }
            });

            // open comments modal
            $(document).on("click", ".comments-btn", function() {
                current_post_id = $(this).data('postid');
                renderComments();
                $('#commentsModal').modal('show');
            });

            function renderComments() {
                var post = getPost(current_post_id);
                $('#commentsList').html('');
                if (!post) {
                    return;
                }
                $('#likeCount').text((post.total_likes || 0) + ' like(s)');
                $('#likeToggleBtn').toggleClass('btn-primary', !!post.is_like).toggleClass(
                    'btn-outline-primary', !post.is_like);
                var comments = post.comments || [];
                if (!comments.length) {
                    $('#commentsList').html('<p class="text-muted">No comments yet.</p>');
                }
                var sessionUserId = {{ session('user_id') ?? 0 }};
                var canDeleteAnyComment = {{ (session('user_permissions.societymodule.postcomment.delete') == '1' || in_array(session('admin_role'), [1, 2])) ? 'true' : 'false' }};
                $.each(comments, function(key, comment) {
                    var actionBtns = '';
                    if (comment.id) {
                        actionBtns +=
                            `<button type="button" data-type="comment" data-parenttype="post" data-itemid="${comment.id}" class="report-btn btn btn-warning btn-rounded btn-sm float-right ml-1"><i class="ri-flag-line"></i></button>`;
                    }
                    if (comment.user_id && comment.user_id != sessionUserId) {
                        actionBtns +=
                            `<button type="button" data-userid="${comment.user_id}" class="block-user-btn btn btn-dark btn-rounded btn-sm float-right ml-1"><i class="ri-user-unfollow-line"></i></button>`;
                    }
                    if (comment.id && (canDeleteAnyComment || comment.created_by == sessionUserId)) {
                        actionBtns +=
                            `<button type="button" data-commentid="${comment.id}" class="del-comment-btn btn btn-danger btn-rounded btn-sm float-right"><i class="ri-delete-bin-fill"></i></button>`;
                    }
                    $('#commentsList').append(
                        `<div class="comment-item">
                            <b>${comment.family_person_name || 'Admin'}</b>
                            ${actionBtns}
                            <div>${comment.comment || ''}</div>
                        </div>`);
                });
            }

            // like/unlike post
            $('#likeToggleBtn').on('click', function() {
                if (!current_post_id) {
                    return;
                }
                loadershow();
                ajaxRequest('POST', "{{ route('post.postlike') }}", {
                    token: "{{ session()->get('api_token') }}",
                    company_id: "{{ session()->get('company_id') }}",
                    user_id: "{{ session()->get('user_id') }}",
                    post_id: current_post_id,
                    family_person_id: $('#comment_person').val() || ''
                }).done(function(response) {
                    if (response.status == 200) {
                        Toast.fire({
                            icon: "success",
                            title: response.message
                        });
                        loaddata();
                        var post = getPost(current_post_id);
                        if (post) {
                            post.is_like = !post.is_like;
                            post.total_likes = (post.total_likes || 0) + (post.is_like ? 1 : -1);
                        }
                        renderComments();
                    } else {
                        Toast.fire({
                            icon: "error",
                            title: response.message || 'Something went wrong!'
                        });
                    }
                    loaderhide();
                }).fail(function(xhr) {
                    loaderhide();
                    handleAjaxError(xhr);
                });
            });

            // add comment
            $('#commentaddform').submit(function(event) {
                event.preventDefault();
                if (!current_post_id) {
                    return;
                }
                loadershow();
                var personId = $('#comment_person').val() || '';
                var commentText = $('#comment_text').val();
                ajaxRequest('POST', "{{ route('post.postComment') }}", {
                    token: "{{ session()->get('api_token') }}",
                    company_id: "{{ session()->get('company_id') }}",
                    user_id: "{{ session()->get('user_id') }}",
                    post_id: current_post_id,
                    family_person_id: personId,
                    familyPersonId: personId,
                    comment: commentText
                }).done(function(response) {
                    if (response.status == 200) {
                        Toast.fire({
                            icon: "success",
                            title: response.message
                        });
                        $('#comment_text').val('');
                        var post = getPost(current_post_id);
                        if (post) {
                            post.comments = post.comments || [];
                            post.comments.push({
                                comment: commentText,
                                id: '',
                                created_by: {{ session('user_id') ?? 0 }},
                                family_person_name: $('#comment_person option:selected')
                                    .text().replace(/\s*\(\d+\)\s*$/, '') || 'Admin'
                            });
                            post.total_comments = (post.total_comments || 0) + 1;
                        }
                        renderComments();
                        loaddata();
                    } else {
                        Toast.fire({
                            icon: "error",
                            title: response.message || 'Something went wrong!'
                        });
                    }
                    loaderhide();
                }).fail(function(xhr) {
                    loaderhide();
                    handleAjaxError(xhr);
                });
            });

            // report content
            $(document).on("click", ".report-btn", function() {
                $('#report_type').val($(this).data('type'));
                $('#report_item_id').val($(this).data('itemid'));
                $('#report_parent_type').val($(this).data('parenttype') || '');
                $('#reportTypeLabel').text($(this).data('type'));
                $('#report_reason').val('');
                $('#report_details').val('');
                $('#reportModal').modal('show');
            });

            $('#reportform').submit(function(event) {
                event.preventDefault();
                loadershow();
                ajaxRequest('POST', "{{ route('report.store') }}", {
                    token: "{{ session()->get('api_token') }}",
                    company_id: "{{ session()->get('company_id') }}",
                    user_id: "{{ session()->get('user_id') }}",
                    type: $('#report_type').val(),
                    item_id: $('#report_item_id').val(),
                    parent_type: $('#report_parent_type').val(),
                    reason: $('#report_reason').val(),
                    details: $('#report_details').val()
                }).done(function(response) {
                    loaderhide();
                    if (response.status == 200) {
                        $('#reportModal').modal('hide');
                        Toast.fire({
                            icon: "success",
                            title: response.message || 'Report submitted'
                        });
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
            });

            // block user
            $(document).on("click", ".block-user-btn", function() {
                var targetUserId = $(this).data('userid');
                let blockUrl = "{{ route('block.store', '__uid__') }}".replace('__uid__', targetUserId);
                showConfirmationDialog(
                    'Are you sure?',
                    'to block this user? Their posts, jobs, events, comments and notifications will be hidden from you.',
                    'Yes, block',
                    'No, cancel',
                    'question',
                    () => {
                        loadershow();
                        ajaxRequest('POST', blockUrl, {
                            token: "{{ session()->get('api_token') }}",
                            company_id: "{{ session()->get('company_id') }}",
                            user_id: "{{ session()->get('user_id') }}",
                        }).done(function(response) {
                            loaderhide();
                            if (response.status == 200) {
                                Toast.fire({
                                    icon: "success",
                                    title: response.message || 'User blocked'
                                });
                                loaddata();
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

            // delete comment
            $(document).on("click", ".del-comment-btn", function() {
                var commentId = $(this).data('commentid');
                let commentDeleteUrl = "{{ route('post.deletePostComment', '__deleteId__') }}"
                    .replace('__deleteId__', commentId);
                showConfirmationDialog(
                    'Are you sure?',
                    'to delete this comment ?',
                    'Yes, delete',
                    'No, cancel',
                    'question',
                    () => {
                        loadershow();
                        ajaxRequest('PUT', commentDeleteUrl, {
                            token: "{{ session()->get('api_token') }}",
                            company_id: "{{ session()->get('company_id') }}",
                            user_id: "{{ session()->get('user_id') }}",
                        }).done(function(response) {
                            if (response.status == 200) {
                                Toast.fire({
                                    icon: "success",
                                    title: "succesfully deleted"
                                });
                                var post = getPost(current_post_id);
                                if (post) {
                                    post.comments = (post.comments || []).filter(
                                        function(c) {
                                            return c.id != commentId;
                                        });
                                    post.total_comments = Math.max(0, (post
                                        .total_comments || 1) - 1);
                                }
                                renderComments();
                                loaddata();
                            } else {
                                Toast.fire({
                                    icon: "error",
                                    title: response.message ||
                                        'something went wrong!'
                                });
                            }
                            loaderhide();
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
