// resources/js/Pages/Backend/Newsletter/Index.jsx

import { useState, useEffect, useMemo } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '../../../layouts/AuthenticatedLayout';
import EmailContentEditor, { buildPreviewDocument } from './Components/EmailContentEditor';
import {
  FaEnvelope,
  FaSearch,
  FaTrash,
  FaPaperPlane,
  FaCheckCircle,
  FaTimesCircle,
  FaSpinner,
  FaUserPlus,
  FaUsers,
  FaExclamationTriangle,
  FaFilter,
  FaSortUp,
  FaSortDown,
  FaEye,
  FaCopy,
  FaSync,
  FaTimes,
  FaHistory,
  FaInbox,
} from 'react-icons/fa';
import Swal from '../../../lib/swal';

export default function NewsletterIndex({
  subscribers,
  stats = {},
  filters = {},
  campaigns: campaignsList = { data: [] },
}) {
  const EMPTY_PAGE = { data: [], links: [] };
  const subscriberRows = useMemo(() => subscribers?.data ?? [], [subscribers]);
  const subscriberMeta = subscribers ?? EMPTY_PAGE;
  const { flash } = usePage().props;
  const campaignRows = useMemo(() => campaignsList?.data ?? [], [campaignsList]);

  const [emailContent, setEmailContent] = useState('<h1 style="margin:0 0 16px 0;font-size:28px;color:#0f233c;">Hello Subscriber</h1>\n<p style="margin:0 0 16px 0;font-size:16px;line-height:26px;color:#33455c;">This is an example newsletter email. Replace this content with your own HTML/CSS design.</p>');
  const [emailSubject, setEmailSubject] = useState('');
  const [sendingEmail, setSendingEmail] = useState(false);
  const [sortDirection, setSortDirection] = useState('desc');
  const [sortField, setSortField] = useState('subscribed_at');
  const [searchTerm, setSearchTerm] = useState(filters.search || '');
  const [showSendEmailModal, setShowSendEmailModal] = useState(false);
  const [showAddModal, setShowAddModal] = useState(false);
  const [newEmail, setNewEmail] = useState('');
  const [newName, setNewName] = useState('');
  const [addingSubscriber, setAddingSubscriber] = useState(false);
  const [viewCampaign, setViewCampaign] = useState(null);
  const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
  const [recipientModal, setRecipientModal] = useState(null); // { kind, rows }
  const [activeTab, setActiveTab] = useState('subscribers');

  const statCards = [
    {
      key: 'total',
      label: 'Total Subscribers',
      value: stats.total ?? 0,
      icon: <FaUsers />,
      tone: 'from-indigo-500 to-indigo-600',
      ring: 'ring-indigo-100',
      chip: 'bg-indigo-50 text-indigo-600',
    },
    {
      key: 'subscribed',
      label: 'Active',
      value: stats.subscribed ?? 0,
      icon: <FaCheckCircle />,
      tone: 'from-emerald-500 to-emerald-600',
      ring: 'ring-emerald-100',
      chip: 'bg-emerald-50 text-emerald-600',
    },
    {
      key: 'unsubscribed',
      label: 'Unsubscribed',
      value: stats.unsubscribed ?? 0,
      icon: <FaTimesCircle />,
      tone: 'from-rose-500 to-rose-600',
      ring: 'ring-rose-100',
      chip: 'bg-rose-50 text-rose-600',
    },
    {
      key: 'today',
      label: 'New Today',
      value: stats.today ?? 0,
      icon: <FaUserPlus />,
      tone: 'from-violet-500 to-violet-600',
      ring: 'ring-violet-100',
      chip: 'bg-violet-50 text-violet-600',
    },
  ];

  useEffect(() => {
    if (flash?.success) {
      Swal.fire({
        icon: 'success',
        title: 'Success',
        text: flash.success,
        timer: 3000,
        showConfirmButton: false,
      });
    }
    if (flash?.error) {
      Swal.fire({
        icon: 'error',
        title: 'Error',
        text: flash.error,
        confirmButtonColor: '#4f46e5',
      });
    }
  }, [flash]);

  // Handle search
  const handleSearch = (e) => {
    e.preventDefault();
    router.get(
      route('backend.newsletter.index'),
      { search: searchTerm, status: statusFilter },
      { preserveState: true }
    );
  };

  // Handle filter change
  const handleStatusFilter = (status) => {
    setStatusFilter(status);
    router.get(
      route('backend.newsletter.index'),
      { search: searchTerm, status },
      { preserveState: true }
    );
  };

  // Handle sort
  const handleSort = (field) => {
    const newDirection = sortField === field && sortDirection === 'desc' ? 'asc' : 'desc';
    setSortField(field);
    setSortDirection(newDirection);
    router.get(
      route('backend.newsletter.index'),
      {
        search: searchTerm,
        status: statusFilter,
        sort: field,
        direction: newDirection,
      },
      { preserveState: true }
    );
  };


  const handleLoadCampaign = (campaign) => {
    setEmailSubject(campaign.subject ?? '');
    setEmailContent(campaign.html_content ?? campaign.content ?? '');
    setShowSendEmailModal(true);
  };

  const handleSendBulkEmail = () => {
    setShowSendEmailModal(true);
  };

  const handleSendEmail = () => {
    if (!emailSubject.trim() || !emailContent.trim()) {
      Swal.fire({
        icon: 'warning',
        title: 'Missing Fields',
        text: 'Please fill in both subject and content.',
        confirmButtonColor: '#4f46e5',
      });
      return;
    }

    setSendingEmail(true);
    router.post(
      route('backend.newsletter.send-bulk'),
      {
        subject: emailSubject,
        content: emailContent,
      },
      {
        preserveScroll: true,
        onSuccess: (page) => {
          setSendingEmail(false);
          setShowSendEmailModal(false);
          setEmailSubject('');
          setEmailContent('');

          const message = page.props.flash?.success || 'Campaign started!';
          Swal.fire({
            icon: 'success',
            title: 'Campaign Started',
            text: message,
            timer: 3000,
            showConfirmButton: false,
          });
        },
        onError: (errors) => {
          setSendingEmail(false);
          const errorMessage = errors.message || 'Something went wrong.';
          Swal.fire({
            icon: 'error',
            title: 'Send Failed',
            text: errorMessage,
            confirmButtonColor: '#4f46e5',
          });
        },
      }
    );
  };

  const getStatusBadge = (status) => {
    const badges = {
      subscribed: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
      unsubscribed: 'bg-rose-50 text-rose-700 ring-rose-200',
      bounced: 'bg-amber-50 text-amber-700 ring-amber-200',
    };
    return badges[status] || 'bg-slate-50 text-slate-700 ring-slate-200';
  };

  const getStatusIcon = (status) => {
    if (status === 'subscribed') return <FaCheckCircle className="text-emerald-500" />;
    if (status === 'unsubscribed') return <FaTimesCircle className="text-rose-500" />;
    return <FaExclamationTriangle className="text-amber-500" />;
  };

  const loadRecipients = async (campaignId, kind) => {
    const r = await fetch(route('backend.newsletter.campaign.recipients', campaignId));
    const d = await r.json();
    const rows = d[kind] || [];
    setRecipientModal({ kind, rows });
  };

  const renderHistoryList = () => (
    <div className="space-y-3">
      {campaignRows.map((c) => {
        const total = c.total_subscribers ?? 0;
        const done = (c.sent_count ?? 0) + (c.failed_count ?? 0);
        const pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
        const inProgress = Math.max(0, total - done);
        const isProcessing = c.status === 'processing' || c.status === 'pending';
        const barColor = c.status === 'failed'
          ? 'bg-rose-500'
          : isProcessing
            ? 'bg-indigo-500'
            : 'bg-emerald-500';

        return (
          <div
            key={c.id}
            className="group rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-indigo-200 hover:shadow-md"
          >
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2">
                  <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                    <FaEnvelope size={13} />
                  </div>
                  <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-slate-900">
                      {c.subject}
                    </p>
                    <p className="text-[11px] text-slate-500">
                      {c.created_at
                        ? new Date(c.created_at).toLocaleString()
                        : 'Unknown date'}
                    </p>
                  </div>
                </div>

                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-500">
                  <span className="inline-flex items-center gap-1">
                    <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                    sent {c.sent_count ?? 0}
                  </span>
                  <span className="inline-flex items-center gap-1">
                    <span className="h-1.5 w-1.5 rounded-full bg-rose-500" />
                    failed {c.failed_count ?? 0}
                  </span>
                  <span className="inline-flex items-center gap-1">
                    <span className="h-1.5 w-1.5 rounded-full bg-slate-400" />
                    in progress {inProgress}
                  </span>
                  <span
                    className={`ml-auto inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide ring-1 ${c.status === 'failed'
                        ? 'bg-rose-50 text-rose-700 ring-rose-200'
                        : isProcessing
                          ? 'bg-indigo-50 text-indigo-700 ring-indigo-200'
                          : 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                      }`}
                  >
                    {c.status}
                  </span>
                </div>

                <div className="mt-2">
                  <div className="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                    <div
                      className={`h-full rounded-full transition-all duration-500 ${barColor}`}
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                  <p className="mt-1 text-right text-[10px] font-medium text-slate-400">
                    {pct}%
                  </p>
                </div>
              </div>

              <div className="flex items-center gap-1">
                <button
                  onClick={() => setViewCampaign(c)}
                  title="View"
                  className="rounded-lg p-2 text-indigo-600 transition hover:bg-indigo-50"
                >
                  <FaEye size={13} />
                </button>
                <button
                  onClick={() => {
                    navigator.clipboard?.writeText(c.html_content ?? c.content ?? '');
                  }}
                  title="Copy"
                  className="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100"
                >
                  <FaCopy size={13} />
                </button>
                <button
                  onClick={() => loadRecipients(c.id, 'success')}
                  title="Success list"
                  className="rounded-lg p-2 text-emerald-600 transition hover:bg-emerald-50"
                >
                  <FaCheckCircle size={13} />
                </button>
                <button
                  onClick={() => loadRecipients(c.id, 'failed')}
                  title="Failed list"
                  className="rounded-lg p-2 text-rose-600 transition hover:bg-rose-50"
                >
                  <FaTimesCircle size={13} />
                </button>
              </div>
            </div>
          </div>
        );
      })}

      {campaignRows.length === 0 && (
        <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50/50 py-16 text-center">
          <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-white text-slate-400 shadow-sm">
            <FaHistory size={18} />
          </div>
          <p className="text-sm font-medium text-slate-700">No newsletters sent yet</p>
          <p className="mt-1 text-xs text-slate-500">
            Campaigns you start will appear here with live progress.
          </p>
        </div>
      )}
    </div>
  );

  return (
    <AuthenticatedLayout>
      <Head title="Newsletter" />

      <div className="min-h-screen bg-slate-50 p-3 sm:p-6">
        <div className="mx-auto max-w-[1600px]">
          {/* Header */}
          <div className="mb-5 flex flex-col gap-4 sm:mb-7 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex items-center gap-3">
              <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white shadow-lg shadow-indigo-200">
                <FaEnvelope size={18} />
              </div>
              <div>
                <h1 className="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                  Newsletter
                </h1>
                <p className="text-xs text-slate-500 sm:text-sm">
                  Manage subscribers and track email campaigns
                </p>
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <button
                onClick={() => router.reload()}
                title="Refresh"
                className="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-sm transition hover:border-slate-300 hover:bg-slate-50 sm:text-sm"
              >
                <FaSync size={12} />
                Refresh
              </button>
              <button
                onClick={() => setShowAddModal(true)}
                className="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-3 py-2 text-xs font-medium text-white shadow-sm transition hover:bg-violet-700 sm:text-sm"
              >
                <FaUserPlus size={12} />
                Add Subscriber
              </button>
<button
                onClick={handleSendBulkEmail}
                className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-2 text-xs font-medium text-white shadow-sm transition hover:bg-indigo-700 sm:text-sm"
              >
                <FaPaperPlane size={12} />
                Send to all active
              </button>
            </div>
          </div>

          {/* Stats Cards */}
          <div className="mb-5 grid grid-cols-2 gap-3 sm:mb-7 lg:grid-cols-4 lg:gap-4">
            {statCards.map((stat) => (
              <div
                key={stat.key}
                className={`relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm ring-1 ring-inset ${stat.ring} transition hover:shadow-md`}
              >
                <div className="flex items-start justify-between">
                  <div>
                    <p className="text-[11px] font-medium uppercase tracking-wide text-slate-500 sm:text-xs">
                      {stat.label}
                    </p>
                    <p className="mt-1.5 text-2xl font-bold text-slate-900 sm:text-3xl">
                      {stat.value}
                    </p>
                  </div>
                  <div
                    className={`flex h-10 w-10 items-center justify-center rounded-xl text-base sm:text-lg ${stat.chip}`}
                  >
                    {stat.icon}
                  </div>
                </div>
                <div
                  className={`absolute inset-x-0 bottom-0 h-1 bg-gradient-to-r ${stat.tone}`}
                />
              </div>
            ))}
          </div>

          {/* Tabs */}
          <div className="mb-5 flex items-center gap-1 rounded-xl border border-slate-200 bg-white p-1 shadow-sm sm:mb-6">
            <button
              className={`flex-1 rounded-lg px-3 py-2 text-xs font-medium transition sm:flex-none sm:px-4 sm:text-sm ${activeTab === 'subscribers'
                  ? 'bg-indigo-600 text-white shadow-sm'
                  : 'text-slate-600 hover:bg-slate-50'
                }`}
              onClick={() => setActiveTab('subscribers')}
            >
              <span className="inline-flex items-center gap-1.5">
                <FaInbox size={12} />
                Subscribers
              </span>
            </button>
            <button
              className={`flex-1 rounded-lg px-3 py-2 text-xs font-medium transition sm:flex-none sm:px-4 sm:text-sm ${activeTab === 'history'
                  ? 'bg-indigo-600 text-white shadow-sm'
                  : 'text-slate-600 hover:bg-slate-50'
                }`}
              onClick={() => setActiveTab('history')}
            >
              <span className="inline-flex items-center gap-1.5">
                <FaHistory size={12} />
                History
                {campaignRows.length > 0 && (
                  <span
                    className={`ml-0.5 inline-flex items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${activeTab === 'history'
                        ? 'bg-white/20 text-white'
                        : 'bg-indigo-50 text-indigo-700'
                      }`}
                  >
                    {campaignRows.length}
                  </span>
                )}
              </span>
            </button>
          </div>

          {/* Subscribers Tab */}
          {activeTab === 'subscribers' && (
            <>
              {/* Filters */}
              <div className="mb-4 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
                <div className="flex flex-wrap items-center gap-2 sm:gap-3">
                  <form onSubmit={handleSearch} className="min-w-[200px] flex-1">
                    <div className="relative">
                      <FaSearch
                        className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"
                        size={12}
                      />
                      <input
                        type="text"
                        value={searchTerm}
                        onChange={(e) => setSearchTerm(e.target.value)}
                        placeholder="Search by email or name..."
                        className="w-full rounded-lg border border-slate-200 bg-slate-50 py-2 pl-9 pr-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-2 focus:ring-indigo-100"
                      />
                    </div>
                  </form>

                  <div className="relative">
                    <FaFilter
                      className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"
                      size={11}
                    />
                    <select
                      value={statusFilter}
                      onChange={(e) => handleStatusFilter(e.target.value)}
                      className="appearance-none rounded-lg border border-slate-200 bg-slate-50 py-2 pl-8 pr-8 text-sm text-slate-700 outline-none transition focus:border-indigo-400 focus:bg-white focus:ring-2 focus:ring-indigo-100"
                    >
                      <option value="all">All Status</option>
                      <option value="subscribed">Active</option>
                      <option value="unsubscribed">Unsubscribed</option>
                      <option value="bounced">Bounced</option>
                    </select>
                    <FaSortDown
                      className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-slate-400"
                      size={10}
                    />
                  </div>

</div>
              </div>
              {/* Table */}
              <div className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div className="overflow-x-auto">
                  <table className="w-full">
                    <thead className="border-b border-slate-200 bg-slate-50/70">
                      <tr>
                        <th className="px-3 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                          <button
                            onClick={() => handleSort('email')}
                            className="inline-flex items-center gap-1 transition hover:text-slate-800"
                          >
                            Email
                            {sortField === 'email' &&
                              (sortDirection === 'desc' ? (
                                <FaSortDown size={10} />
                              ) : (
                                <FaSortUp size={10} />
                              ))}
                          </button>
                        </th>
                        <th className="px-3 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                          Name
                        </th>
                        <th className="px-3 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                          <button
                            onClick={() => handleSort('status')}
                            className="inline-flex items-center gap-1 transition hover:text-slate-800"
                          >
                            Status
                            {sortField === 'status' &&
                              (sortDirection === 'desc' ? (
                                <FaSortDown size={10} />
                              ) : (
                                <FaSortUp size={10} />
                              ))}
                          </button>
                        </th>
                        <th className="hidden px-3 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500 sm:table-cell">
                          <button
                            onClick={() => handleSort('subscribed_at')}
                            className="inline-flex items-center gap-1 transition hover:text-slate-800"
                          >
                            Subscribed
                            {sortField === 'subscribed_at' &&
                              (sortDirection === 'desc' ? (
                                <FaSortDown size={10} />
                              ) : (
                                <FaSortUp size={10} />
                              ))}
                          </button>
                        </th>
                        <th className="hidden px-3 py-3 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500 md:table-cell">
                          Source
                        </th>
                        <th className="px-3 py-3 text-right text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                          Actions
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {subscriberRows.length === 0 ? (
                        <tr>
                          <td colSpan="6" className="px-4 py-16 text-center">
                            <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-50 text-slate-400">
                              <FaInbox size={18} />
                            </div>
                            <p className="text-sm font-medium text-slate-700">
                              No subscribers found
                            </p>
                            <p className="mt-1 text-xs text-slate-500">
                              Try adjusting your filters or add a new subscriber.
                            </p>
                          </td>
                        </tr>
                      ) : (
                        subscriberRows.map((subscriber) => (
                          <tr
                            key={subscriber.id}
                            className="transition hover:bg-slate-50/60"
                          >
                            <td className="px-3 py-3">
                              <div className="flex items-center gap-2">
                                <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                                  <FaEnvelope size={11} />
                                </div>
                                <span className="max-w-[140px] truncate text-sm font-medium text-slate-800 sm:max-w-none">
                                  {subscriber.email}
                                </span>
                              </div>
                            </td>
                            <td className="px-3 py-3 text-sm text-slate-600">
                              {subscriber.name || (
                                <span className="text-slate-300">—</span>
                              )}
                            </td>
                            <td className="px-3 py-3">
                              <span
                                className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset ${getStatusBadge(
                                  subscriber.status
                                )}`}
                              >
                                {getStatusIcon(subscriber.status)}
                                {subscriber.status.charAt(0).toUpperCase() +
                                  subscriber.status.slice(1)}
                              </span>
                            </td>
                            <td className="hidden px-3 py-3 text-sm text-slate-500 sm:table-cell">
                              {subscriber.subscribed_at
                                ? new Date(
                                  subscriber.subscribed_at
                                ).toLocaleDateString()
                                : '—'}
                            </td>
                            <td className="hidden px-3 py-3 text-sm text-slate-500 md:table-cell">
                              {subscriber.source || 'website'}
                            </td>
                            <td className="px-3 py-3 text-right">
                              <div className="flex items-center justify-end gap-1">
                                {subscriber.status === 'subscribed' && (
                                  <button
                                    onClick={() => {
                                      Swal.fire({
                                        title: 'Unsubscribe?',
                                        text: `Unsubscribe ${subscriber.email}?`,
                                        icon: 'warning',
                                        showCancelButton: true,
                                        confirmButtonColor: '#e11d48',
                                        cancelButtonColor: '#64748b',
                                        confirmButtonText: 'Yes, unsubscribe',
                                      }).then((result) => {
                                        if (result.isConfirmed) {
                                          router.post(
                                            route(
                                              'backend.newsletter.unsubscribe',
                                              subscriber.id
                                            ),
                                            {},
                                            {
                                              preserveScroll: true,
                                              onSuccess: () => {
                                                Swal.fire({
                                                  icon: 'success',
                                                  title: 'Unsubscribed!',
                                                  timer: 1500,
                                                  showConfirmButton: false,
                                                });
                                              },
                                            }
                                          );
                                        }
                                      });
                                    }}
                                    className="rounded-lg p-1.5 text-amber-600 transition hover:bg-amber-50"
                                    title="Unsubscribe"
                                  >
                                    <FaTimesCircle size={13} />
                                  </button>
                                )}
                                {subscriber.status === 'unsubscribed' && (
                                  <button
                                    onClick={() => {
                                      router.post(
                                        route(
                                          'backend.newsletter.resubscribe',
                                          subscriber.id
                                        ),
                                        {},
                                        {
                                          preserveScroll: true,
                                          onSuccess: () => {
                                            Swal.fire({
                                              icon: 'success',
                                              title: 'Resubscribed!',
                                              timer: 1500,
                                              showConfirmButton: false,
                                            });
                                          },
                                        }
                                      );
                                    }}
                                    className="rounded-lg p-1.5 text-emerald-600 transition hover:bg-emerald-50"
                                    title="Resubscribe"
                                  >
                                    <FaCheckCircle size={13} />
                                  </button>
                                )}
                                <button
                                  onClick={() => {
                                    Swal.fire({
                                      title: 'Delete Subscriber?',
                                      text: `Delete ${subscriber.email}? This cannot be undone.`,
                                      icon: 'warning',
                                      showCancelButton: true,
                                      confirmButtonColor: '#e11d48',
                                      cancelButtonColor: '#64748b',
                                      confirmButtonText: 'Delete',
                                    }).then((result) => {
                                      if (result.isConfirmed) {
                                        router.delete(
                                          route(
                                            'backend.newsletter.destroy',
                                            subscriber.id
                                          ),
                                          {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                              Swal.fire({
                                                icon: 'success',
                                                title: 'Deleted!',
                                                timer: 1500,
                                                showConfirmButton: false,
                                              });
                                            },
                                          }
                                        );
                                      }
                                    });
                                  }}
                                  className="rounded-lg p-1.5 text-rose-600 transition hover:bg-rose-50"
                                  title="Delete"
                                >
                                  <FaTrash size={13} />
                                </button>
                              </div>
                            </td>
                          </tr>
                        ))
                      )}
                    </tbody>
                  </table>
                </div>

                {/* Pagination */}
                {subscriberMeta.links && subscriberMeta.links.length > 3 && (
                  <div className="flex flex-col items-center justify-between gap-2 border-t border-slate-100 px-4 py-3 sm:flex-row">
                    <p className="text-xs text-slate-500">
                      Showing {subscriberMeta.from || 0} to{' '}
                      {subscriberMeta.to || 0} of {subscriberMeta.total || 0}{' '}
                      results
                    </p>
                    <div className="flex flex-wrap items-center gap-1">
                      {subscriberMeta.links.map((link, index) => (
                        <button
                          key={index}
                          onClick={() => {
                            if (link.url && !link.active) {
                              router.get(link.url, {}, { preserveState: true });
                            }
                          }}
                          dangerouslySetInnerHTML={{ __html: link.label }}
                          className={`rounded-md px-2.5 py-1 text-xs font-medium transition ${link.active
                              ? 'bg-indigo-600 text-white'
                              : link.url
                                ? 'text-slate-600 hover:bg-slate-100'
                                : 'cursor-not-allowed text-slate-300'
                            }`}
                        />
                      ))}
                    </div>
                  </div>
                )}
              </div>
            </>
          )}

          {/* History Tab */}
          {activeTab === 'history' && (
            <div className="rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
              {renderHistoryList()}
            </div>
          )}
        </div>
      </div>

      {/* Recipient list modal */}
      {recipientModal && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm sm:p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) setRecipientModal(null);
          }}
        >
          <div className="max-h-[80vh] w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div className="flex items-center gap-2">
                <span
                  className={`flex h-8 w-8 items-center justify-center rounded-lg ${recipientModal.kind === 'success'
                      ? 'bg-emerald-50 text-emerald-600'
                      : 'bg-rose-50 text-rose-600'
                    }`}
                >
                  {recipientModal.kind === 'success' ? (
                    <FaCheckCircle size={13} />
                  ) : (
                    <FaTimesCircle size={13} />
                  )}
                </span>
                <h2 className="text-base font-semibold text-slate-900">
                  {recipientModal.kind === 'success'
                    ? 'Success list'
                    : 'Failed list'}
                </h2>
              </div>
              <button
                onClick={() => setRecipientModal(null)}
                className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
              >
                <FaTimes size={13} />
              </button>
            </div>
            <div className="max-h-[60vh] overflow-y-auto px-5 py-4">
              {recipientModal.rows.length === 0 ? (
                <p className="py-6 text-center text-sm text-slate-500">
                  No recipients yet.
                </p>
              ) : (
                <ul className="space-y-1.5">
                  {recipientModal.rows.map((r, i) => (
                    <li
                      key={i}
                      className="flex items-start gap-2 rounded-lg border border-slate-100 px-3 py-2 text-sm"
                    >
                      <FaEnvelope
                        size={11}
                        className="mt-1 shrink-0 text-slate-400"
                      />
                      <div className="min-w-0">
                        <p className="truncate font-medium text-slate-800">
                          {r.email}
                        </p>
                        {r.error_message && (
                          <p className="mt-0.5 text-[11px] text-rose-600">
                            {r.error_message}
                          </p>
                        )}
                      </div>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </div>
      )}

      {/* View newsletter modal */}
      {viewCampaign && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm sm:p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) setViewCampaign(null);
          }}
        >
          <div className="max-h-[90vh] w-full max-w-4xl overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div className="flex items-center gap-2">
                <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                  <FaEye size={13} />
                </span>
                <h2 className="truncate text-base font-semibold text-slate-900">
                  {viewCampaign.subject}
                </h2>
              </div>
              <div className="flex items-center gap-2">
                <button
                  onClick={() => {
                    handleLoadCampaign(viewCampaign);
                    setViewCampaign(null);
                  }}
                  className="rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 transition hover:bg-indigo-100"
                >
                  Load into editor
                </button>
                <button
                  onClick={() => setViewCampaign(null)}
                  className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                >
                  <FaTimes size={13} />
                </button>
              </div>
            </div>
            <div className="p-4">
              <iframe
                title="Newsletter preview"
                srcDoc={buildPreviewDocument(
                  viewCampaign.html_content ?? viewCampaign.content ?? ''
                )}
                sandbox=""
                className="h-[600px] w-full rounded-lg border border-slate-200"
              />
            </div>
          </div>
        </div>
      )}

      {/* Send Email Modal */}
      {showSendEmailModal && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm sm:p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) setShowSendEmailModal(false);
          }}
        >
          <div className="max-h-[95vh] w-full max-w-6xl overflow-y-auto rounded-2xl bg-white shadow-2xl sm:max-h-[90vh]">
            <div className="sticky top-0 z-10 flex items-center justify-between border-b border-slate-100 bg-white px-5 py-4">
              <div className="flex items-center gap-3">
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white shadow-md">
                  <FaPaperPlane size={14} />
                </span>
                <div>
                  <h2 className="text-base font-semibold text-slate-900 sm:text-lg">
                    Send Newsletter
                  </h2>
                  <p className="text-xs text-slate-500">
                    Sending to all active subscribers
                  </p>
                </div>
              </div>
              <button
                onClick={() => setShowSendEmailModal(false)}
                className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
              >
                <FaTimes size={14} />
              </button>
            </div>

            <div className="space-y-4 px-5 py-5">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700 sm:text-sm">
                  Subject <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  value={emailSubject}
                  onChange={(e) => setEmailSubject(e.target.value)}
                  placeholder="Enter email subject..."
                  className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:bg-white focus:ring-2 focus:ring-indigo-100"
                />
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700 sm:text-sm">
                  Content <span className="text-rose-500">*</span>
                </label>
                <EmailContentEditor
                  value={emailContent}
                  onChange={setEmailContent}
                  mergeTags={[]}
                  defaultMode="split"
                  className="mt-1"
                />
              </div>

              <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-800 sm:text-sm">
                <FaExclamationTriangle
                  size={12}
                  className="mt-0.5 shrink-0 text-amber-500"
                />
                <p>
                  <strong className="font-semibold">Note:</strong> This will
                  start a background campaign. Track progress in the History
                  tab on this page.
                </p>
              </div>
            </div>

            <div className="sticky bottom-0 flex flex-col-reverse gap-2 border-t border-slate-100 bg-white px-5 py-4 sm:flex-row sm:justify-end">
              <button
                onClick={() => setShowSendEmailModal(false)}
                className="w-full rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 sm:w-auto"
                disabled={sendingEmail}
              >
                Cancel
              </button>
              <button
                onClick={handleSendEmail}
                disabled={
                  sendingEmail || !emailSubject.trim() || !emailContent.trim()
                }
                className={`inline-flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-5 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-indigo-700 sm:w-auto ${sendingEmail || !emailSubject.trim() || !emailContent.trim()
                    ? 'cursor-not-allowed opacity-50'
                    : ''
                  }`}
              >
                {sendingEmail ? (
                  <>
                    <FaSpinner className="animate-spin" size={13} />
                    Sending...
                  </>
                ) : (
                  <>
                    <FaPaperPlane size={13} />
                    Start Campaign
                  </>
                )}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Add Subscriber Modal */}
      {showAddModal && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm sm:p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) setShowAddModal(false);
          }}
        >
          <div className="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div className="flex items-center gap-3">
                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                  <FaUserPlus size={13} />
                </span>
                <h2 className="text-base font-semibold text-slate-900">
                  Add Subscriber
                </h2>
              </div>
              <button
                onClick={() => setShowAddModal(false)}
                className="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
              >
                <FaTimes size={13} />
              </button>
            </div>
            <div className="space-y-3 px-5 py-5">
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">
                  Email <span className="text-rose-500">*</span>
                </label>
                <input
                  type="email"
                  value={newEmail}
                  onChange={(e) => setNewEmail(e.target.value)}
                  placeholder="email@example.com"
                  className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-violet-400 focus:bg-white focus:ring-2 focus:ring-violet-100"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-slate-700">
                  Name
                </label>
                <input
                  type="text"
                  value={newName}
                  onChange={(e) => setNewName(e.target.value)}
                  placeholder="Optional name"
                  className="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-violet-400 focus:bg-white focus:ring-2 focus:ring-violet-100"
                />
              </div>
            </div>
            <div className="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
              <button
                onClick={() => setShowAddModal(false)}
                className="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
                disabled={addingSubscriber}
              >
                Cancel
              </button>
              <button
                onClick={() => {
                  if (!newEmail.trim()) return;
                  setAddingSubscriber(true);
                  const csrfToken =
                    document
                      .querySelector('meta[name="csrf-token"]')
                      ?.getAttribute('content') ?? '';
                  fetch(route('backend.newsletter.subscribers.store'), {
                    method: 'POST',
                    headers: {
                      'Content-Type': 'application/json',
                      'X-CSRF-TOKEN': csrfToken,
                      Accept: 'application/json',
                    },
                    body: JSON.stringify({ email: newEmail, name: newName }),
                  })
                    .then((r) => r.json())
                    .then((data) => {
                      setAddingSubscriber(false);
                      if (data.success) {
                        setShowAddModal(false);
                        setNewEmail('');
                        setNewName('');
                        Swal.fire({
                          icon: 'success',
                          title: 'Added',
                          timer: 1500,
                          showConfirmButton: false,
                        });
                        router.reload({ only: ['subscribers'] });
                      } else {
                        Swal.fire({
                          icon: 'error',
                          title: 'Failed',
                          text:
                            Object.values(data.errors || {})[0] ??
                            data.message ??
                            'Could not add subscriber.',
                        });
                      }
                    })
                    .catch(() => {
                      setAddingSubscriber(false);
                      Swal.fire({
                        icon: 'error',
                        title: 'Failed',
                        text: 'Could not reach server.',
                      });
                    });
                }}
                disabled={addingSubscriber || !newEmail.trim()}
                className="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50"
              >
                {addingSubscriber && (
                  <FaSpinner className="animate-spin" size={12} />
                )}
                {addingSubscriber ? 'Adding...' : 'Add Subscriber'}
              </button>
            </div>
          </div>
        </div>
      )}
    </AuthenticatedLayout>
  );
}