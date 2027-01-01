// resources/js/Sections/NewsletterHistorySection/NewsletterHistorySection.jsx
//
// Read-only CMS section that renders the Newsletter campaign history as cards.
// The data comes from the `newsletter_campaigns` table (populated when a
// newsletter is sent), so there is intentionally NO editor for this section:
// editing a newsletter belongs in the Newsletter area, not the CMS.

import React, { useState } from 'react';
import { FaEnvelope, FaEye, FaChartBar, FaTimes } from 'react-icons/fa';
import { hasValue } from '../../utils/sectionHelpers';

const STATUS_STYLES = {
  completed: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  processing: 'bg-blue-50 text-blue-700 ring-blue-200',
  pending: 'bg-amber-50 text-amber-700 ring-amber-200',
  failed: 'bg-red-50 text-red-700 ring-red-200',
  draft: 'bg-slate-100 text-slate-700 ring-slate-200',
};

const NewsletterHistorySection = ({
  data,
  sectionTitle = 'Newsletter History',
  bgColor = 'bg-white',
  paddingY = 'py-12 sm:py-16 md:py-20 lg:py-25 xl:py-30 2xl:py-37.5',
  paddingX = 'px-5 sm:px-8 md:px-12 lg:px-20 xl:px-30 2xl:px-50',
  sectionClassName = '',
  sectionId = 'newsletter-history-section',
}) => {
  const [selected, setSelected] = useState(null);

  let newsletters = data;

  if (newsletters && !Array.isArray(newsletters)) {
    newsletters = newsletters.data || newsletters.results || newsletters.items || [];
  }

  if (!Array.isArray(newsletters) || newsletters.length === 0) {
    return null;
  }

  const formatDate = (value) => {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
    });
  };

  const statusLabel = (status) => (status ? String(status).charAt(0).toUpperCase() + String(status).slice(1) : 'Unknown');

  const sentCount = (item) => Number(item.sent_count ?? item.sent ?? 0);
  const failedCount = (item) => Number(item.failed_count ?? item.failed ?? 0);
  const totalCount = (item) => Number(item.total_subscribers ?? item.total ?? 0);

  return (
    <section id={sectionId} className={`${bgColor} ${paddingX} ${paddingY} ${sectionClassName}`}>
      <div className="mb-6 sm:mb-8 md:mb-10 lg:mb-12">
        <h2 className="text-[#080C14] font-extrabold text-[24px] sm:text-[28px] md:text-[32px] lg:text-[40px] xl:text-[44px] 2xl:text-[50px] leading-tight text-left">
          {sectionTitle}
        </h2>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5 md:gap-6 lg:gap-5 xl:gap-7.5 items-stretch">
        {newsletters.map((newsletter, index) => {
          const sent = sentCount(newsletter);
          const failed = failedCount(newsletter);
          const total = totalCount(newsletter);
          const progress = total > 0 ? Math.round(((sent + failed) / total) * 100) : 0;
          const status = newsletter.status || 'unknown';

          return (
            <div
              key={newsletter.id ?? `newsletter-${index}`}
              className="text-black flex h-full min-w-0 flex-col rounded-2xl bg-white p-4 sm:p-5 md:p-6 lg:p-5 xl:p-7.5 shadow-2xl transition-shadow duration-300 hover:shadow-3xl"
            >
              <div className="mb-3 sm:mb-4 flex items-start justify-between gap-3">
                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#009BE2]/10 text-[#009BE2]">
                  <FaEnvelope size={18} />
                </div>
                <span className={`inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset ${STATUS_STYLES[status] ?? STATUS_STYLES.draft}`}>
                  {statusLabel(status)}
                </span>
              </div>

              <h3 className="mb-2 text-[17px] sm:text-[19px] md:text-[21px] font-semibold leading-snug text-[#080C14]">
                {hasValue(newsletter.subject) ? newsletter.subject : 'Untitled newsletter'}
              </h3>

              <p className="mb-4 text-[12px] sm:text-[13px] text-gray-500">
                {formatDate(newsletter.created_at) || 'Date unavailable'}
              </p>

              <div className="mb-3 flex items-center gap-2 text-[11px] sm:text-[12px] text-gray-600">
                <FaChartBar size={13} className="text-[#009BE2]" />
                <span>
                  Sent <span className="font-semibold text-gray-900">{sent}</span>
                  {' · '}Failed <span className="font-semibold text-gray-900">{failed}</span>
                  {total > 0 && <> · Of {total}</>}
                </span>
              </div>

              <div className="mb-4 h-1.5 w-full overflow-hidden rounded-full bg-gray-200">
                <div
                  className={`h-full rounded-full transition-all duration-500 ${status === 'failed' ? 'bg-red-600' : status === 'processing' ? 'bg-blue-600' : 'bg-emerald-600'}`}
                  style={{ width: `${Math.min(100, progress)}%` }}
                />
              </div>

              <div className="mt-auto flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => setSelected(newsletter)}
                  className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl border border-[#E8E8EB] px-3 py-2 text-[12px] sm:text-[13px] font-medium text-gray-700 transition-colors hover:bg-gray-50 cursor-pointer"
                >
                  <FaEye size={14} />
                  View newsletter
                </button>
              </div>
            </div>
          );
        })}
      </div>

      {selected && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3 sm:p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) setSelected(null);
          }}
        >
          <div className="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-gray-200 px-4 py-3 sm:px-5">
              <h3 className="truncate text-base font-semibold text-gray-900">{selected.subject || 'Newsletter'}</h3>
              <button
                type="button"
                onClick={() => setSelected(null)}
                className="rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100"
                aria-label="Close"
              >
                <FaTimes size={16} />
              </button>
            </div>
            <div className="flex-1 overflow-auto bg-gray-50 p-3 sm:p-5">
              <iframe
                title={`Preview: ${selected.subject || 'Newsletter'}`}
                srcDoc={`<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body>${selected.html_content ?? selected.content ?? ''}</body></html>`}
                sandbox=""
                className="h-[70vh] w-full rounded-xl border border-gray-200 bg-white"
              />
            </div>
          </div>
        </div>
      )}
    </section>
  );
};

export default NewsletterHistorySection;