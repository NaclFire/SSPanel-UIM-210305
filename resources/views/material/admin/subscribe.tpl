{include file='admin/main.tpl'}

<main class="content">
    <style>
        #search_start_date,
        #search_end_date {
            padding-right: 14px;
        }

        #detail_section {
            display: none;
        }
    </style>
    <div class="content-header ui-content-header">
        <div class="container">
            <h1 class="content-heading">订阅记录</h1>
        </div>
    </div>
    <div class="container">
        <div class="col-lg-12 col-sm-12">
            <section class="content-inner margin-top-no">
                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <p>选择开始日期和结束日期后点击「搜索」，按用户汇总该时间范围内的订阅次数。日期留空表示不限时间。</p>
                            <div class="row collapse in" id="search_group">
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="search_start_date">开始日期</label>
                                        <input class="form-control maxwidth-edit" id="search_start_date" type="date">
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="search_end_date">结束日期</label>
                                        <input class="form-control maxwidth-edit" id="search_end_date" type="date">
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label">
                                        <button class="btn btn-brand" id="search" type="button">搜索</button>
                                    </div>
                                </div>
                            </div>
                            <p class="text-muted">打开页面时不加载数据，点击「搜索」后显示用户订阅汇总。</p>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <h4>用户订阅汇总</h4>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table id="summary_table" class="mdl-data-table" cellspacing="0" width="100%">
                        <thead>
                        <tr>
                            <th>用户ID</th>
                            <th>用户名</th>
                            <th>邮箱</th>
                            <th>订阅次数</th>
                            <th>详细</th>
                        </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>

                <div id="detail_section">
                    <div class="card">
                        <div class="card-main">
                            <div class="card-inner">
                                <h4>全部订阅记录 <span id="detail_user_info" class="text-muted"></span></h4>
                                <p class="text-muted">以下为该用户在本次搜索时间范围内的全部订阅记录。</p>
                            </div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table id="detail_table" class="mdl-data-table" cellspacing="0" width="100%">
                            <thead>
                            <tr>
                                <th>ID</th>
                                <th>用户名</th>
                                <th>用户ID</th>
                                <th>邮箱</th>
                                <th>类型</th>
                                <th>IP</th>
                                <th>归属地</th>
                                <th>时间</th>
                                <th>User-Agent</th>
                            </tr>
                            </thead>
                            <tbody>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</main>

{include file='admin/footer.tpl'}

<script>
    let summaryTable
    let detailTable
    let searchStartDate = ''
    let searchEndDate = ''
    let detailUserId = 0

    function searchSubscribeSummary() {
        searchStartDate = $$getValue('search_start_date')
        searchEndDate = $$getValue('search_end_date')
        detailUserId = 0

        $('#detail_section').hide()
        if (detailTable) {
            detailTable.clear()
        }
        if (summaryTable) {
            summaryTable.ajax.reload(null, true)
        }
    }

    $('#search').on('click', function () {
        searchSubscribeSummary()
    })

    window.addEventListener('load', () => {
        summaryTable = $('#summary_table').DataTable({
            ajax: {
                url: '/admin/subscribe/summary/ajax',
                type: 'POST',
                data: function (d) {
                    d.start_date = searchStartDate
                    d.end_date = searchEndDate
                }
            },
            processing: true,
            serverSide: true,
            order: [[0, 'desc']],
            // 打开页面时不请求数据，点击搜索后再加载
            deferLoading: 0,
            columnDefs: [
                {
                    targets: ['_all'],
                    className: 'mdl-data-table__cell--non-numeric'
                }
            ],
            columns: [
                { data: 'user_id' },
                { data: 'user_name' },
                { data: 'email' },
                { data: 'count' },
                {
                    data: 'user_id',
                    orderable: false,
                    render: function (data) {
                        return '<button type="button" class="btn btn-flat btn-brand subscribe-detail" data-user-id="' + parseInt(data, 10) + '">详细</button>'
                    }
                }
            ],
            {include file='table/lang_chinese.tpl'}
        })

        detailTable = $('#detail_table').DataTable({
            ajax: {
                url: '/admin/subscribe/detail/ajax',
                type: 'POST',
                data: function (d) {
                    d.user_id = detailUserId
                    d.start_date = searchStartDate
                    d.end_date = searchEndDate
                }
            },
            processing: true,
            serverSide: true,
            order: [[0, 'desc']],
            // 点击「详细」后再加载
            deferLoading: 0,
            columnDefs: [
                {
                    targets: ['_all'],
                    className: 'mdl-data-table__cell--non-numeric'
                }
            ],
            columns: [
                { data: 'id' },
                { data: 'user_name' },
                { data: 'user_id' },
                { data: 'email' },
                { data: 'subscribe_type' },
                { data: 'request_ip' },
                { data: 'location' },
                { data: 'request_time' },
                { data: 'request_user_agent' }
            ],
            {include file='table/lang_chinese.tpl'}
        })

        $('#summary_table').on('click', '.subscribe-detail', function () {
            const row = summaryTable.row($(this).closest('tr')).data()
            detailUserId = parseInt($(this).data('user-id'), 10) || 0
            const userName = row && row.user_name ? row.user_name : ''

            $('#detail_user_info').text('（用户 ID：' + detailUserId + (userName ? ' / ' + userName : '') + '）')
            $('#detail_section').show()
            detailTable.columns.adjust()
            detailTable.ajax.reload(null, true)
        })
    })
</script>
