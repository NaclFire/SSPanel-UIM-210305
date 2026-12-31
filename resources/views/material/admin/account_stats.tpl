{include file='admin/main.tpl'}

<main class="content">
    <style>
        #start_date,
        #end_date {
            padding-right: 14px;
        }

        /* 汇总卡片：压缩内边距，长金额时按容器宽度自动缩小字号，保证居中且完整显示 */
        .account-stat-card .card-inner {
            margin: 16px 4px;
            padding: 0 4px;
        }

        .account-stat-card p {
            margin: 0 0 6px;
            font-size: 13px;
            color: #9a9a9a;
        }

        .account-stat-value {
            font-size: 22px;
            font-size: min(22px, 14cqi);
            line-height: 1.3;
            margin: 0;
            white-space: nowrap;
            text-align: center;
            letter-spacing: -0.01em;
            font-variant-numeric: tabular-nums;
        }

        .account-stat-card {
            container-type: inline-size;
        }
    </style>
    <div class="content-header ui-content-header">
        <div class="container">
            <h1 class="content-heading">账号统计</h1>
        </div>
    </div>
    <div class="container">
        <section class="content-inner margin-top-no">
            <div class="card">
                <div class="card-main">
                    <div class="card-inner">
                        {if $user->isAdmin()}
                            <p>选择代理账号，查看其名下用户的新开通与续费情况，以及代理账户余额。</p>
                            <p>点击「查看我的统计」可直接查看当前登录账号自己名下的数据。</p>
                        {else}
                            <p>查看当前登录账号名下用户的新开通与续费情况。</p>
                        {/if}
                        <p>时间范围留空表示全部时间；新开通/续费按用户历史首笔订单判定；订单金额按原价统计，实际支付按每笔实付统计，折扣金额为两者差额。</p>
                        <form method="get" action="/admin/account_stats">
                            <div class="row">
                                {if $user->isAdmin()}
                                    <div class="col-sm-4">
                                        <div class="form-group form-group-label control-highlight-custom">
                                            <label class="floating-label" for="salesman_id">代理账号</label>
                                            <select class="form-control maxwidth-edit" id="salesman_id" name="salesman_id">
                                                <option value="0">请选择代理账号</option>
                                                {if $isSelf}
                                                    <option value="{$user->id}" selected>{$user->user_name}（自己）</option>
                                                {/if}
                                                {foreach $salesmen as $salesman}
                                                    <option value="{$salesman->id}" {if $salesmanId == $salesman->id}selected{/if}>
                                                        {$salesman->user_name}（ID: {$salesman->id}）
                                                    </option>
                                                {/foreach}
                                            </select>
                                        </div>
                                    </div>
                                {/if}
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="start_date">开始日期</label>
                                        <input class="form-control maxwidth-edit" id="start_date" name="start_date"
                                               type="date" value="{$startDate}">
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="form-group form-group-label control-highlight-custom">
                                        <label class="floating-label" for="end_date">结束日期</label>
                                        <input class="form-control maxwidth-edit" id="end_date" name="end_date"
                                               type="date" value="{$endDate}">
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-brand">查看统计</button>
                            {if $user->isAdmin()}
                                <a class="btn btn-flat" id="account_stats_self"
                                   href="/admin/account_stats?salesman_id={$user->id}{if $startDate != ''}&amp;start_date={$startDate}{/if}{if $endDate != ''}&amp;end_date={$endDate}{/if}">查看我的统计</a>
                            {else}
                                <span class="text-black-hint">当前登录账号：{$user->user_name}，仅显示自己名下的统计信息。</span>
                            {/if}
                        </form>
                    </div>
                </div>
            </div>

            {if $selectedSalesman != null}
                <div class="row">
                    <div class="col-sm-6 col-md-4 col-lg-2">
                        <div class="card account-stat-card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>新开通</p>
                                    <h2 class="account-stat-value">{$newCount}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2">
                        <div class="card account-stat-card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>续费</p>
                                    <h2 class="account-stat-value">{$renewCount}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2">
                        <div class="card account-stat-card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>订单总数</p>
                                    <h2 class="account-stat-value">{$totalCount}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2">
                        <div class="card account-stat-card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>订单金额</p>
                                    <h2 class="account-stat-value">{$orderTotal}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2">
                        <div class="card account-stat-card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>实际支付</p>
                                    <h2 class="account-stat-value">{$paidTotal}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-md-4 col-lg-2">
                        <div class="card account-stat-card">
                            <div class="card-main">
                                <div class="card-inner text-center">
                                    <p>折扣金额</p>
                                    <h2 class="account-stat-value">{$discountTotal}</h2>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {if !$isSelf}
                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <div class="row">
                                <div class="col-sm-8">
                                    <p>代理账户余额</p>
                                    <h2 id="salesman_balance">{$salesmanBalance}</h2>
                                    <p class="text-black-hint">正数充值，负数扣减；开启管理员余额变动记录后会写入该代理的充值明细。</p>
                                </div>
                                <div class="col-sm-4 text-right" style="padding-top: 24px;">
                                    <button class="btn btn-brand" type="button" id="balance_adjust_show">充值 / 调整</button>
                                    <a class="btn btn-flat" href="/admin/user/{$selectedSalesman->id}/code">充值明细</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                {/if}

                <div class="row">
                    <div class="col-sm-6">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner">
                                    <h4>新开通套餐</h4>
                                    {if $newShopStats}
                                        <table class="table table-hover">
                                            <thead>
                                            <tr>
                                                <th>套餐</th>
                                                <th>数量</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            {foreach $newShopStats as $stat}
                                                <tr>
                                                    <td>{$stat.name}</td>
                                                    <td>{$stat.count}</td>
                                                </tr>
                                            {/foreach}
                                            </tbody>
                                        </table>
                                    {else}
                                        <p>暂无数据</p>
                                    {/if}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="card">
                            <div class="card-main">
                                <div class="card-inner">
                                    <h4>续费套餐</h4>
                                    {if $renewShopStats}
                                        <table class="table table-hover">
                                            <thead>
                                            <tr>
                                                <th>套餐</th>
                                                <th>数量</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            {foreach $renewShopStats as $stat}
                                                <tr>
                                                    <td>{$stat.name}</td>
                                                    <td>{$stat.count}</td>
                                                </tr>
                                            {/foreach}
                                            </tbody>
                                        </table>
                                    {else}
                                        <p>暂无数据</p>
                                    {/if}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <h4>订单明细</h4>
                            <p>显示表项:
                                {include file='table/checkbox.tpl'}
                            </p>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    {include file='table/table.tpl'}
                </div>

                {if !$isSelf}
                <div aria-hidden="true" class="modal modal-va-middle fade" id="balance_modal" role="dialog"
                     tabindex="-1">
                    <div class="modal-dialog modal-xs">
                        <div class="modal-content">
                            <div class="modal-heading">
                                <a class="modal-close" data-dismiss="modal">×</a>
                                <h2 class="modal-title">充值 / 调整余额</h2>
                            </div>
                            <div class="modal-inner">
                                <p>当前余额：<span id="balance_modal_current">{$salesmanBalance}</span></p>
                                <div class="form-group form-group-label"
                                     style="display: flex; align-items: center;">
                                    <label class="floating-label" for="balance_amount">调整金额</label>
                                    <input class="form-control" id="balance_amount" type="number" step="0.01"
                                           value="" style="flex: 1 1 auto; width: auto; min-width: 0;">
                                    <span class="text-black-hint"
                                          style="margin-left: 10px; white-space: nowrap;">正数充值，负数扣减。</span>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <p class="text-right">
                                    <button class="btn btn-flat btn-brand-accent waves-attach waves-effect"
                                            data-dismiss="modal" type="button">取消
                                    </button>
                                    <button class="btn btn-flat btn-brand waves-attach" id="balance_submit"
                                            type="button">确定
                                    </button>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                {/if}
                {include file='dialog.tpl'}
            {/if}
        </section>
    </div>
</main>

{include file='admin/footer.tpl'}

{if $selectedSalesman != null}
<script>
    {include file='table/js_1.tpl'}
    window.addEventListener('load', () => {
        {include file='table/js_2.tpl'}

        {if !$isSelf}
        $$.getElementById('balance_adjust_show').addEventListener('click', () => {
            $('#balance_modal').modal();
        });

        $$.getElementById('balance_submit').addEventListener('click', () => {
            var amount = $$getValue('balance_amount');
            if (amount === '' || isNaN(amount) || Number(amount) === 0) {
                $("#result").modal();
                $$.getElementById('msg').innerHTML = '请输入不为 0 的调整金额';
                return;
            }
            $.ajax({
                type: 'POST',
                url: '/admin/account_stats/balance',
                dataType: 'json',
                data: {
                    salesman_id: {$salesmanId},
                    amount: amount
                },
                success: data => {
                    if (data.ret) {
                        $('#balance_modal').modal('hide');
                        $$.getElementById('salesman_balance').innerHTML = data.balance;
                        $$.getElementById('balance_modal_current').innerHTML = data.balance;
                        $$.getElementById('balance_amount').value = '';
                    }
                    $("#result").modal();
                    $$.getElementById('msg').innerHTML = data.msg;
                },
                error: jqXHR => {
                    $("#result").modal();
                    $$.getElementById('msg').innerHTML = `${ldelim}jqXHR{rdelim} 发生了错误。`;
                }
            });
        });
        {/if}
    })
</script>
{/if}