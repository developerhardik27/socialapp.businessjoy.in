@php
    $folder = session('folder_name');
@endphp
@extends($folder . '.admin.Layout.masterlayout')
@section('page_title')
    {{ config('app.name') }} - Notification Settings
@endsection
@section('title')
    Notification Settings
@endsection

@php
    $notificationSettingKeys = [
        'notify_posts' => 'Posts',
        'notify_jobs' => 'Jobs',
        'notify_events' => 'Events',
        'notify_biodata' => 'Biodata',
        'notify_policies' => 'Policies',
        'notify_likes' => 'Likes on my posts/jobs/events',
        'notify_comments' => 'Comments on my posts/jobs/events',
        'notify_meetings' => 'Karobari meetings',
        'notify_meeting_reminders' => 'Meeting reminders (24h / 4h)',
        'notify_birthdays' => 'Member birthdays',
        'show_birthday' => 'Announce my birthday to others',
    ];
@endphp

@section('form-content')
    <form id="notificationsettingsform">
        @csrf
        <input type="hidden" name="user_id" value="{{ session('user_id') }}" />
        <input type="hidden" name="company_id" value="{{ session('company_id') }}" />
        <input type="hidden" name="token" value="{{ session('api_token') }}" />

        <div class="form-group">
            <div class="form-row">
                <div class="col-sm-12 mb-2">
                    <small class="text-muted">
                        Turning a switch off stops the push notification only &mdash; the notification still
                        appears in your bell list. "Announce my birthday" off removes you from the birthday
                        announcement and the birthdays list entirely.
                    </small>
                </div>
                @foreach ($notificationSettingKeys as $key => $label)
                    <div class="col-sm-6 mb-3">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input notif-setting" id="{{ $key }}"
                                name="{{ $key }}" value="1" checked>
                            <label class="custom-control-label" for="{{ $key }}">{{ $label }}</label>
                        </div>
                    </div>
                @endforeach
                <div class="col-sm-12">
                    <button type="submit" class="btn btn-primary float-right my-0">Save</button>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('ajax')
    <script>
        $('document').ready(function() {
            loaderhide();

            function loaddata() {
                loadershow();
                $.ajax({
                    type: 'GET',
                    url: "{{ route('user.settings.show') }}",
                    data: {
                        token: "{{ session()->get('api_token') }}",
                        company_id: "{{ session()->get('company_id') }}",
                        user_id: "{{ session()->get('user_id') }}"
                    },
                    success: function(response) {
                        if (response.status == 200 && response.data) {
                            $('.notif-setting').each(function() {
                                $(this).prop('checked', !!response.data[this.name]);
                            });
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

            $('#notificationsettingsform').submit(function(event) {
                event.preventDefault();
                loadershow();
                var formdata = $(this).serialize();
                // unchecked switches are not serialized - send them as 0
                $('.notif-setting').each(function() {
                    if (!$(this).is(':checked')) {
                        formdata += '&' + this.name + '=0';
                    }
                });
                ajaxRequest('PUT', "{{ route('user.settings.update') }}", formdata)
                    .done(function(response) {
                        loaderhide();
                        if (response.status == 200) {
                            Toast.fire({
                                icon: "success",
                                title: 'Notification settings saved!'
                            });
                        } else {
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
                    });
            });
        });
    </script>
@endpush
