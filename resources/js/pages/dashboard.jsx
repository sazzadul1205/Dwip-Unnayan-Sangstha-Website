/* eslint-disable camelcase */
// resources/js/Pages/Dashboard.jsx

// React
import { Head, Link, usePage } from '@inertiajs/react';
import { useState, useEffect } from 'react';

// Icons
import {
  FiBriefcase,
  FiFileText,
  FiUsers,
  FiTrendingUp,
  FiCheckCircle,
  FiClock,
  FiStar,
  FiBarChart2,
  FiBell,
  FiActivity,
  FiSmile,
  FiTarget,
  FiThumbsUp,
  FiShield,
  FiMapPin,
  FiEye,
  FiBookOpen,
  FiFolder,
  FiMail,
  FiLayers,
  FiArrowUpRight,
  FiArrowDownRight,
} from 'react-icons/fi';

import AuthenticatedLayout from '../layouts/AuthenticatedLayout';
import { getCspNonce } from '../utils/cspStyles';

const Dashboard = () => {
  const { auth, dashboardData } = usePage().props;
  const user = auth?.user;

  // Extract dashboard data from props
  const { role, job_seeker, admin_staff, permissions = [] } = dashboardData || {};

  const hasPermission = (perm) => {
    if (!Array.isArray(permissions)) return false;
    if (permissions.includes('*') || permissions.includes('dashboard.admin') || permissions.includes('dashboard.*')) return true;
    return permissions.includes(perm);
  };

  const canViewCms = hasPermission('cms.dashboard') || hasPermission('cms.view') || hasPermission('blogs.view') || hasPermission('programs.view') || hasPermission('publications.view') || hasPermission('about.view');
  const canViewNewsletter = hasPermission('newsletter.view');
  const canViewStatistics = hasPermission('dashboard.admin') || hasPermission('dashboard.employer') || hasPermission('statistics.view');
  const canViewUsers = hasPermission('users.view');
  const canViewJobs = hasPermission('jobs.view') || hasPermission('listing.view');

  const [greeting, setGreeting] = useState('');
  useEffect(() => {
    // Set greeting based on time of day
    const hour = new Date().getHours();
    if (hour < 12) setGreeting('Good morning');
    else if (hour < 18) setGreeting('Good afternoon');
    else setGreeting('Good evening');

  }, []);

  // Stat Card Component - Responsive
  const StatCard = ({ title, value, icon: Icon, color, suffix = '' }) => (
    <div className="group bg-white dark:bg-gray-800 rounded-xl sm:rounded-2xl p-4 sm:p-6 shadow-lg hover:shadow-xl transition-all duration-500 transform hover:-translate-y-1">
      <div className="flex items-center justify-between">
        <div className="flex-1 min-w-0">
          <p className="text-xs sm:text-sm font-medium text-gray-500 dark:text-gray-400 truncate">{title}</p>
          <p className="text-xl sm:text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mt-1 sm:mt-2 truncate">
            {value}{suffix}
          </p>
        </div>
        <div className={`p-2 sm:p-3 rounded-xl bg-linear-to-br ${color} shadow-lg transform group-hover:scale-110 transition-transform duration-300 shrink-0 ml-2 sm:ml-3`}>
          <Icon className="w-4 h-4 sm:w-5 sm:h-5 md:w-6 md:h-6 text-white" />
        </div>
      </div>
    </div>
  );

  // Activity Item Component - Responsive
  const ActivityItem = ({ icon: Icon, title, time, color, status }) => (
    <div className="flex items-center gap-2 sm:gap-3 p-2 sm:p-3 rounded-xl hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-all duration-300 cursor-pointer group">
      <div className={`p-1.5 sm:p-2 rounded-lg bg-linear-to-br ${color} shadow-md group-hover:scale-110 transition-transform duration-300 shrink-0`}>
        <Icon className="w-4 h-4 sm:w-5 sm:h-5 text-white" />
      </div>
      <div className="flex-1 min-w-0">
        <div className="flex items-center justify-between gap-2 flex-wrap">
          <p className="text-xs sm:text-sm font-medium text-gray-900 dark:text-white truncate">{title}</p>
          {status && (
            <span className={`text-[10px] sm:text-xs px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-full whitespace-nowrap ${status === 'success' ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' :
              status === 'warning' ? 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400' :
                'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400'
              }`}>
              {status === 'success' ? 'Completed' : status === 'warning' ? 'Pending' : 'New'}
            </span>
          )}
        </div>
        <p className="text-[10px] sm:text-xs text-gray-500 dark:text-gray-400 mt-0.5 sm:mt-1">{time}</p>
      </div>
    </div>
  );

  // Quick Action Button - Responsive
  const QuickAction = ({ icon: Icon, label, color, onClick }) => (
    <button
      onClick={onClick}
      className="flex flex-col items-center gap-1 sm:gap-2 p-3 sm:p-4 rounded-xl bg-white dark:bg-gray-800 shadow-md hover:shadow-xl transition-all duration-300 transform hover:-translate-y-1 group w-full"
    >
      <div className={`p-2 sm:p-3 rounded-lg bg-linear-to-br ${color} shadow-lg group-hover:scale-110 transition-transform duration-300`}>
        <Icon className="w-4 h-4 sm:w-5 sm:h-5 text-white" />
      </div>
      <span className="text-[10px] sm:text-xs font-medium text-gray-700 dark:text-gray-300 text-center leading-tight">{label}</span>
    </button>
  );

  // Build Job Seeker Stats from real data
  const buildJobSeekerStats = () => {
    if (!job_seeker) return [];
    const s = job_seeker.summary;
    return [
      { title: 'Applications Sent', value: s.total_applications || 0, icon: FiFileText, color: 'from-blue-500 to-blue-600', suffix: '' },
      { title: 'Shortlisted', value: s.shortlisted_applications || 0, icon: FiStar, color: 'from-green-500 to-emerald-600', suffix: '' },
      { title: 'Interviews', value: s.interviews || 0, icon: FiClock, color: 'from-purple-500 to-purple-600', suffix: '' },
      { title: 'Profile Views', value: s.views_on_profile || 0, icon: FiEye, color: 'from-yellow-500 to-orange-600', suffix: '' }
    ];
  };

  // Build Admin/Staff Stats from real data
  const buildAdminStats = () => {
    if (!admin_staff) return [];
    const s = admin_staff.summary;
    const cms = admin_staff?.cms || {};
    const stats = [
      { title: 'Total Users', value: s.total_users || 0, icon: FiUsers, color: 'from-blue-500 to-blue-600', suffix: '' },
      { title: 'Active Jobs', value: s.active_jobs || 0, icon: FiBriefcase, color: 'from-green-500 to-emerald-600', suffix: '' },
      { title: 'Total Applications', value: s.total_applications || 0, icon: FiFileText, color: 'from-purple-500 to-purple-600', suffix: '' },
      { title: 'CMS Pages', value: (cms?.pages?.active || 0) + (cms?.blogs?.active || 0) + (cms?.programs?.active || 0) + (cms?.publications?.active || 0), icon: FiBookOpen, color: 'from-pink-500 to-rose-600', suffix: '' },
    ];
    return stats;
  };

  const buildCmsStats = () => {
    if (!admin_staff?.cms) return null;
    const cms = admin_staff.cms;
    const sections = cms?.sections || {};
    const integrity = cms?.integrity || {};
    return [
      { title: 'Pages', value: `${cms?.pages?.active || 0}/${cms?.pages?.total || 0}`, icon: FiFileText, color: 'from-blue-500 to-blue-600', description: `${cms?.pages?.drafts || 0} drafts` },
      { title: 'Blogs', value: `${cms?.blogs?.active || 0}/${cms?.blogs?.total || 0}`, icon: FiBookOpen, color: 'from-green-500 to-emerald-600', description: `${cms?.blogs?.featured || 0} featured` },
      { title: 'Programs', value: `${cms?.programs?.active || 0}/${cms?.programs?.total || 0}`, icon: FiFolder, color: 'from-purple-500 to-purple-600', description: 'Active / Total' },
      { title: 'Publications', value: `${cms?.publications?.active || 0}/${cms?.publications?.total || 0}`, icon: FiBookOpen, color: 'from-orange-500 to-red-600', description: 'Active / Total' },
      { title: 'Sections', value: `${sections?.enabled || 0}/${sections?.total || 0}`, icon: FiLayers, color: 'from-teal-500 to-cyan-600', description: `${sections?.disabled || 0} disabled` },
      { title: 'Orphan Pages', value: integrity?.orphan_pages || 0, icon: FiMapPin, color: integrity?.orphan_pages ? 'from-red-500 to-pink-600' : 'from-gray-400 to-gray-500', description: 'Pages without sections' },
    ];
  };

  const buildNewsletterStats = () => {
    if (!admin_staff?.newsletter) return null;
    const n = admin_staff.newsletter;
    const subs = n?.subscribers || {};
    const campaigns = n?.campaigns || {};
    return [
      { title: 'Subscribers', value: subs?.total || 0, icon: FiMail, color: 'from-indigo-500 to-purple-600', description: `${subs?.new_30d || 0} new this month` },
      { title: 'Campaigns', value: campaigns?.total || 0, icon: FiBarChart2, color: 'from-amber-500 to-orange-600', description: `${campaigns?.sent || 0} sent` },
    ];
  };

  // Get activities based on role
  const getActivities = () => {
    // Job Seeker - use recent notifications
    if (role === 'job_seeker' && job_seeker) {
      const notifications = job_seeker.recent_notifications || [];
      if (notifications.length > 0) {
        return notifications.slice(0, 4).map((n) => ({
          icon: n.read_at ? FiBell : FiCheckCircle,
          title: n.title || 'Application updated',
          time: n.created_at ? new Date(n.created_at).toLocaleString() : 'Recently',
          color: n.read_at ? 'from-slate-500 to-slate-600' : 'from-blue-500 to-cyan-600',
          status: n.read_at ? 'success' : 'new',
        }));
      }

      // Fallback - use recent applications
      const apps = job_seeker.recent_applications || [];
      if (apps.length > 0) {
        return apps.slice(0, 4).map((app) => ({
          icon: app.status === 'shortlisted' ? FiStar : FiFileText,
          title: `Application for ${app.job_title} at ${app.company}`,
          time: app.applied_at ? new Date(app.applied_at).toLocaleString() : 'Recently',
          color: app.status === 'shortlisted' ? 'from-green-500 to-emerald-600' : 'from-blue-500 to-cyan-600',
          status: app.status === 'shortlisted' ? 'success' : app.status === 'pending' ? 'warning' : 'new',
        }));
      }

      return [
        { icon: FiCheckCircle, title: 'Start exploring jobs to find your perfect match', time: 'Get started', color: 'from-blue-500 to-cyan-600', status: 'new' },
        { icon: FiTarget, title: 'Complete your profile to attract recruiters', time: `Profile: ${job_seeker.summary?.profile_completion || 0}%`, color: 'from-purple-500 to-purple-600', status: 'warning' }
      ];
    }

    if (role === 'admin' || role === 'staff') {
      const apps = admin_staff.recent_applications || [];
      if (apps.length > 0) {
        return apps.slice(0, 3).map((app) => ({
          icon: FiUsers,
          title: `${app.applicant} applied for ${app.job_title} at ${app.company}`,
          time: app.submitted_at ? new Date(app.submitted_at).toLocaleString() : 'Recently',
          color: app.status === 'shortlisted' ? 'from-green-500 to-emerald-600' : 'from-blue-500 to-cyan-600',
          status: app.status === 'shortlisted' ? 'success' : app.status === 'pending' ? 'warning' : 'new',
        }));
      }

      const recentContent = admin_staff?.cms?.recent_content || [];
      if (recentContent.length > 0) {
        return recentContent.slice(0, 3).map((item) => ({
          icon: FiBookOpen,
          title: `Content updated: ${item.title}`,
          time: item.updated_at ? new Date(item.updated_at).toLocaleString() : 'Recently',
          color: item.is_active ? 'from-green-500 to-emerald-600' : 'from-yellow-500 to-orange-600',
          status: item.is_active ? 'success' : 'warning',
        }));
      }

      return [
        { icon: FiTrendingUp, title: `View platform analytics: ${admin_staff.trend?.views_last_30_days || 0} views in 30 days`, time: 'Last 30 days', color: 'from-blue-500 to-cyan-600', status: 'new' },
        { icon: FiBriefcase, title: `${admin_staff.trend?.jobs_last_30_days || 0} new jobs posted`, time: 'Last 30 days', color: 'from-green-500 to-emerald-600', status: 'success' }
      ];
    }

    return [];
  };

  // Get Quick Actions based on role
  const getQuickActions = () => {
    const actions = [];

    if (role === 'job_seeker') {
      actions.push(
        { icon: FiFileText, label: 'Browse Jobs', color: 'from-blue-500 to-blue-600', onClick: () => window.location.href = '/backend/seeker/jobs' },
        { icon: FiTarget, label: 'Complete Profile', color: 'from-green-500 to-emerald-600', onClick: () => window.location.href = '/complete-profile' },
        { icon: FiActivity, label: 'My Applications', color: 'from-purple-500 to-purple-600', onClick: () => window.location.href = '/backend/apply' },
        { icon: FiBell, label: 'Notifications', color: 'from-orange-500 to-red-600', onClick: () => window.location.href = '/backend/notifications' }
      );
    }

    if (role === 'admin' || role === 'staff') {
      actions.push(
        { icon: FiUsers, label: 'Manage Users', color: 'from-blue-500 to-blue-600', onClick: () => window.location.href = '/backend/users', permission: 'users.view' },
        { icon: FiBriefcase, label: 'Manage Jobs', color: 'from-green-500 to-emerald-600', onClick: () => window.location.href = '/backend/listing', permission: 'jobs.view' },
        { icon: FiFileText, label: 'Applications', color: 'from-purple-500 to-purple-600', onClick: () => window.location.href = '/backend/applications', permission: 'applications.view' },
        { icon: FiBarChart2, label: 'Statistics', color: 'from-orange-500 to-red-600', onClick: () => window.location.href = '/backend/statistics', permission: 'dashboard.admin' },
        { icon: FiBookOpen, label: 'CMS', color: 'from-pink-500 to-rose-600', onClick: () => window.location.href = '/backend/cms', permission: 'cms.dashboard' },
        { icon: FiMail, label: 'Newsletter', color: 'from-indigo-500 to-purple-600', onClick: () => window.location.href = '/backend/newsletter', permission: 'newsletter.view' }
      );
    }

    return actions
      .filter(action => !action.permission || hasPermission(action.permission))
      .slice(0, 4);
  };

  // Get stats based on role
  const getStats = () => {
    if (role === 'job_seeker') {
      return buildJobSeekerStats();
    }
    if (role === 'admin' || role === 'staff') {
      return buildAdminStats();
    }
    return [];
  };

  // Get progress data
  const getProgress = () => {
    if (role === 'job_seeker' && job_seeker) {
      return {
        label: job_seeker.progress?.label || 'Profile Completion',
        value: job_seeker.progress?.value || 0,
        unit: '%',
        message: job_seeker.progress?.message || 'Complete your profile to attract more recruiters.'
      };
    }

    if (role === 'admin' || role === 'staff') {
      const trend = admin_staff?.trend || {};
      return {
        label: 'Platform Growth',
        value: Math.min(100, Math.round(((trend.views_last_30_days || 0) / 1000) * 100)),
        unit: '%',
        message: `${trend.applications_last_30_days || 0} applications in the last 30 days. Keep up the good work!`
      };
    }

    return {
      label: 'Getting Started',
      value: 50,
      unit: '%',
      message: 'Explore the platform to unlock more features.'
    };
  };

  // Determine if user can see dashboard
  const stats = getStats();
  const activities = getActivities();
  const quickActions = getQuickActions();
  const progress = getProgress();

  if (stats.length === 0 && activities.length === 0) {
    return (
      <AuthenticatedLayout>
        <Head title="Dashboard" />
        <div className="flex items-center justify-center min-h-[60vh] px-4">
          <div className="text-center">
            <div className="w-16 h-16 sm:w-20 sm:h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
              <FiShield className="w-8 h-8 sm:w-10 sm:h-10 text-gray-400" />
            </div>
            <h2 className="text-lg sm:text-xl font-semibold text-gray-900">Welcome to DUS</h2>
            <p className="text-sm sm:text-base text-gray-500 mt-2">Your dashboard is being prepared.</p>
          </div>
        </div>
      </AuthenticatedLayout>
    );
  }

  return (
    <AuthenticatedLayout>
      <Head title="Dashboard" />

      {/* Welcome Section - Responsive */}
      <div className="mb-4 sm:mb-6 md:mb-8 px-1 sm:px-0">
        <div className="bg-linear-to-r from-blue-600 to-indigo-600 rounded-xl sm:rounded-2xl p-4 sm:p-6 md:p-8 text-white shadow-xl">
          <div className="flex items-center justify-between">
            <div className="flex-1 min-w-0">
              <h1 className="text-lg sm:text-2xl md:text-3xl font-bold mb-1 sm:mb-2 truncate">
                {greeting}, {user?.name || 'User'}! 👋
              </h1>
              <p className="text-blue-100 text-xs sm:text-sm md:text-base truncate">
                {role === 'job_seeker' && "Here's your job search progress at a glance."}
                {role === 'admin' && "Here's what's happening on your platform."}
                {role === 'staff' && "Here's your staff dashboard overview."}
              </p>
            </div>
            <div className="hidden sm:block shrink-0 ml-3">
              <div className="bg-white/10 backdrop-blur-sm rounded-full p-2 sm:p-3">
                <FiSmile className="w-8 h-8 sm:w-10 sm:h-10 md:w-12 md:h-12" />
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Stats Section - Responsive Grid */}
      {stats.length > 0 && (
        <div className="grid grid-cols-1 xs:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 md:gap-6 mb-4 sm:mb-6 md:mb-8">
          {stats.map((stat, index) => (
            <StatCard key={index} {...stat} delay={index * 100} />
          ))}
        </div>
      )}

      {/* Quick Actions - Responsive */}
      {quickActions.length > 0 && (
        <div className="mb-4 sm:mb-6 md:mb-8">
          <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white mb-3 sm:mb-4">Quick Actions</h2>
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 md:gap-4">
            {quickActions.map((action, index) => (
              <QuickAction key={index} {...action} />
            ))}
          </div>
        </div>
      )}

      {/* Recommended Jobs for Job Seekers - Responsive */}
      {role === 'job_seeker' && job_seeker?.recommended_jobs?.length > 0 && (
        <div className="mb-4 sm:mb-6 md:mb-8">
          <div className="flex items-center justify-between mb-3 sm:mb-4">
            <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">Recommended Jobs</h2>
            <Link prefetch href="/backend/seeker/jobs" className="text-xs sm:text-sm text-blue-600 hover:text-blue-700 font-medium">
              View all →
            </Link>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
            {job_seeker.recommended_jobs.slice(0, 3).map((job) => (
              <div key={job.id} className="bg-white dark:bg-gray-800 rounded-xl p-4 sm:p-5 shadow-md hover:shadow-lg transition-all duration-300">
                <h3 className="font-semibold text-gray-900 dark:text-white text-sm sm:text-base truncate">{job.title}</h3>
                <p className="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1 truncate">{job.company}</p>
                <div className="flex items-center gap-2 mt-2 text-xs text-gray-500">
                  <FiMapPin className="w-3 h-3 shrink-0" />
                  <span className="truncate">{job.locations?.join(', ') || 'N/A'}</span>
                </div>
                <div className="flex items-center justify-between mt-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                  <span className="text-[10px] sm:text-xs px-1.5 sm:px-2 py-0.5 sm:py-1 bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 rounded-full truncate">
                    {job.job_type}
                  </span>
                  <span className="text-[10px] sm:text-xs text-gray-500">
                    {job.views_count || 0} views
                  </span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Top Jobs for Admin - Responsive */}
      {canViewJobs && role !== 'job_seeker' && admin_staff?.top_jobs?.length > 0 && (
        <div className="mb-4 sm:mb-6 md:mb-8 animate-fade-in-up animation-delay-500">
          <div className="flex items-center justify-between mb-3 sm:mb-4">
            <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">Top Jobs</h2>
            <a href="/backend/listing" className="text-xs sm:text-sm text-blue-600 hover:text-blue-700 font-medium">
              View all →
            </a>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
            {admin_staff.top_jobs.slice(0, 3).map((job) => (
              <div key={job.id} className="bg-white dark:bg-gray-800 rounded-xl p-4 sm:p-5 shadow-md hover:shadow-lg transition-all duration-300">
                <div className="flex items-start justify-between gap-2">
                  <div className="flex-1 min-w-0">
                    <h3 className="font-semibold text-gray-900 dark:text-white text-sm sm:text-base truncate">{job.title}</h3>
                    <p className="text-xs sm:text-sm text-gray-500 dark:text-gray-400 truncate">{job.company}</p>
                  </div>
                  <span className={`text-[10px] sm:text-xs px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-full whitespace-nowrap shrink-0 ${job.is_active ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400'}`}>
                    {job.is_active ? 'Active' : 'Inactive'}
                  </span>
                </div>
                <div className="flex flex-wrap items-center gap-2 sm:gap-3 mt-2 sm:mt-3 text-[10px] sm:text-xs text-gray-500">
                  <span>📄 {job.applications_count || 0} apps</span>
                  <span>👁️ {job.views_count || 0} views</span>
                  <span>📅 {job.deadline || 'No deadline'}</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* CMS Overview for Admin - Responsive */}
      {canViewCms && role !== 'job_seeker' && (() => {
        const cmsStats = buildCmsStats();
        if (!cmsStats) return null;
        return (
          <div className="mb-4 sm:mb-6 md:mb-8 animate-fade-in-up animation-delay-500">
            <div className="flex items-center justify-between mb-3 sm:mb-4">
              <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">CMS Overview</h2>
              <a href="/backend/cms" className="text-xs sm:text-sm text-blue-600 hover:text-blue-700 font-medium">
                Manage CMS →
              </a>
            </div>
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3">
              {cmsStats.map((stat, idx) => (
                <div key={idx} className="bg-white dark:bg-gray-800 rounded-xl p-3 sm:p-4 shadow-md hover:shadow-lg transition-all duration-300">
                  <div className={`inline-flex items-center justify-center w-8 h-8 rounded-lg bg-linear-to-br ${stat.color} text-white mb-2`}>
                    <stat.icon className="w-4 h-4" />
                  </div>
                  <p className="text-xs text-gray-500 dark:text-gray-400">{stat.title}</p>
                  <p className="text-sm font-semibold text-gray-900 dark:text-white">{stat.value}</p>
                  {stat.description && <p className="text-[10px] text-gray-400 mt-0.5">{stat.description}</p>}
                </div>
              ))}
            </div>
          </div>
        );
      })()}

      {/* Newsletter Overview for Admin - Responsive */}
      {canViewNewsletter && role !== 'job_seeker' && (() => {
        const newsletterStats = buildNewsletterStats();
        if (!newsletterStats) return null;
        return (
          <div className="mb-4 sm:mb-6 md:mb-8 animate-fade-in-up animation-delay-500">
            <div className="flex items-center justify-between mb-3 sm:mb-4">
              <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">Newsletter</h2>
              <a href="/backend/newsletter" className="text-xs sm:text-sm text-blue-600 hover:text-blue-700 font-medium">
                Manage Newsletter →
              </a>
            </div>
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3">
              {newsletterStats.map((stat, idx) => (
                <div key={idx} className="bg-white dark:bg-gray-800 rounded-xl p-3 sm:p-4 shadow-md hover:shadow-lg transition-all duration-300">
                  <div className={`inline-flex items-center justify-center w-8 h-8 rounded-lg bg-linear-to-br ${stat.color} text-white mb-2`}>
                    <stat.icon className="w-4 h-4" />
                  </div>
                  <p className="text-xs text-gray-500 dark:text-gray-400">{stat.title}</p>
                  <p className="text-sm font-semibold text-gray-900 dark:text-white">{stat.value}</p>
                  {stat.description && <p className="text-[10px] text-gray-400 mt-0.5">{stat.description}</p>}
                </div>
              ))}
            </div>
          </div>
        );
      })()}

      {/* Platform Health Summary for Admin - Responsive */}
      {canViewStatistics && role !== 'job_seeker' && admin_staff?.pipeline && (() => {
        const pipeline = admin_staff.pipeline || {};
        const ats = admin_staff?.ats || {};
        const applicants = admin_staff?.applicants || {};

        const healthItems = [
          { label: 'Pending Apps', value: pipeline.pending_total || 0, sub: `${pipeline.pending_unreviewed || 0} unreviewed`, color: 'from-yellow-500 to-orange-600' },
          { label: 'Avg Response', value: pipeline.avg_hours_to_shortlist ? `${pipeline.avg_hours_to_shortlist}h` : '-', sub: 'to shortlist', color: 'from-blue-500 to-cyan-600' },
          { label: 'Stale Rate', value: pipeline.stale_rate ? `${pipeline.stale_rate}%` : '0%', sub: 'older than 7d', color: 'from-red-500 to-pink-600' },
          { label: 'ATS Success', value: ats.success_rate ? `${ats.success_rate}%` : '-', sub: `${ats.completed || 0} scored`, color: 'from-green-500 to-emerald-600' },
          { label: 'Active CVs', value: applicants.with_active_cv || 0, sub: `${applicants.cv_upload_rate || 0}% upload rate`, color: 'from-purple-500 to-pink-600' },
          { label: 'Repeat Seekers', value: applicants.repeat_applicants_30d || 0, sub: 'in 30 days', color: 'from-indigo-500 to-purple-600' },
        ];

        return (
          <div className="mb-4 sm:mb-6 md:mb-8 animate-fade-in-up animation-delay-500">
            <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white mb-3 sm:mb-4">Platform Health</h2>
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3">
              {healthItems.map((item, idx) => (
                <div key={idx} className="bg-white dark:bg-gray-800 rounded-xl p-3 sm:p-4 shadow-md hover:shadow-lg transition-all duration-300">
                  <div className={`inline-flex items-center justify-center w-8 h-8 rounded-lg bg-linear-to-br ${item.color} text-white mb-2`}>
                    <FiActivity className="w-4 h-4" />
                  </div>
                  <p className="text-xs text-gray-500 dark:text-gray-400">{item.label}</p>
                  <p className="text-sm font-semibold text-gray-900 dark:text-white">{item.value}</p>
                  <p className="text-[10px] text-gray-400 mt-0.5">{item.sub}</p>
                </div>
              ))}
            </div>
          </div>
        );
      })()}

      {/* Top Employers for Admin - Responsive */}
      {canViewUsers && role !== 'job_seeker' && admin_staff?.top_employers?.length > 0 && (
        <div className="mb-4 sm:mb-6 md:mb-8 animate-fade-in-up animation-delay-500">
          <div className="flex items-center justify-between mb-3 sm:mb-4">
            <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">Top Employers</h2>
            <a href="/backend/users" className="text-xs sm:text-sm text-blue-600 hover:text-blue-700 font-medium">
              View all →
            </a>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
            {admin_staff.top_employers.slice(0, 3).map((employer) => (
              <div key={employer.id} className="bg-white dark:bg-gray-800 rounded-xl p-4 sm:p-5 shadow-md hover:shadow-lg transition-all duration-300">
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 rounded-full bg-linear-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-semibold shrink-0">
                    {employer.name?.charAt(0) || 'E'}
                  </div>
                  <div className="flex-1 min-w-0">
                    <h3 className="font-semibold text-gray-900 dark:text-white text-sm sm:text-base truncate">{employer.name}</h3>
                    <p className="text-xs text-gray-500 dark:text-gray-400">
                      {employer.active_jobs || 0} active jobs • {employer.applications_count || 0} apps
                    </p>
                  </div>
                </div>
                <div className="flex items-center gap-3 mt-3 pt-3 border-t border-gray-100 dark:border-gray-700 text-[10px] sm:text-xs text-gray-500">
                  <span>📋 {employer.job_listings_count || 0} total jobs</span>
                  <span>📈 {employer.response_rate || 0}% response</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Period Comparison for Admin - Responsive */}
      {canViewStatistics && role !== 'job_seeker' && admin_staff?.comparison && (() => {
        const comp = admin_staff.comparison;
        const metrics = [
          { label: 'Applications', current: comp.applications?.current, previous: comp.applications?.previous, change: comp.applications?.change },
          { label: 'Job Views', current: comp.views?.current, previous: comp.views?.previous, change: comp.views?.change },
          { label: 'New Jobs', current: comp.jobs?.current, previous: comp.jobs?.previous, change: comp.jobs?.change },
          { label: 'Signups', current: comp.signups?.current, previous: comp.signups?.previous, change: comp.signups?.change },
        ];

        return (
          <div className="mb-4 sm:mb-6 md:mb-8 animate-fade-in-up animation-delay-500">
            <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white mb-3 sm:mb-4">Period Comparison</h2>
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3">
              {metrics.map((item, idx) => (
                <div key={idx} className="bg-white dark:bg-gray-800 rounded-xl p-3 sm:p-4 shadow-md hover:shadow-lg transition-all duration-300">
                  <p className="text-xs text-gray-500 dark:text-gray-400">{item.label}</p>
                  <div className="flex items-end gap-2 mt-1">
                    <p className="text-sm font-semibold text-gray-900 dark:text-white">{item.current || 0}</p>
                    {item.change !== null && item.change !== undefined && (
                      <span className={`text-[10px] font-medium flex items-center gap-0.5 ${item.change >= 0 ? 'text-green-600' : 'text-red-600'}`}>
                        {item.change >= 0 ? <FiArrowUpRight size={10} /> : <FiArrowDownRight size={10} />}
                        {Math.abs(item.change)}%
                      </span>
                    )}
                  </div>
                  <p className="text-[10px] text-gray-400 mt-0.5">prev: {item.previous || 0}</p>
                </div>
              ))}
            </div>
          </div>
        );
      })()}

      {/* Bottom Row: Activity + Progress - Responsive */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-3 sm:gap-4 md:gap-6">
        {/* Activity Feed */}
        {activities.length > 0 && (
          <div className="bg-white dark:bg-gray-800 rounded-xl sm:rounded-2xl shadow-lg p-4 sm:p-6">
            <div className="flex items-center justify-between mb-3 sm:mb-4">
              <h2 className="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">Recent Activity</h2>
              <FiActivity className="w-4 h-4 sm:w-5 sm:h-5 text-gray-400" />
            </div>
            <div className="space-y-2 sm:space-y-3">
              {activities.map((activity, index) => (
                <ActivityItem key={index} {...activity} />
              ))}
            </div>
          </div>
        )}

        {/* Progress Card - Responsive */}
        <div className="bg-linear-to-br from-purple-500 to-pink-600 rounded-xl sm:rounded-2xl shadow-lg p-4 sm:p-6">
          <div className="text-white">
            <div className="flex items-center justify-between mb-3 sm:mb-4">
              <h2 className="text-base sm:text-lg font-semibold">{progress.label}</h2>
              <FiThumbsUp className="w-5 h-5 sm:w-6 sm:h-6" />
            </div>
            <div className="mb-3 sm:mb-4">
              <div className="flex justify-between text-xs sm:text-sm mb-1 sm:mb-2">
                <span className="truncate">{progress.label}</span>
                <span className="shrink-0">{progress.value}{progress.unit}</span>
              </div>
              <div className="w-full bg-white/20 rounded-full h-1.5 sm:h-2">
                <div className="bg-white rounded-full h-1.5 sm:h-2 transition-all duration-1000" style={{ width: `${Math.min(progress.value, 100)}%` }} />
              </div>
            </div>
            <p className="text-xs sm:text-sm opacity-90 leading-relaxed">
              {progress.message}
            </p>
          </div>
        </div>
      </div>

      <style nonce={getCspNonce()}>{`
        @keyframes fadeInUp {
          from {
            opacity: 0;
            transform: translateY(30px);
          }
          to {
            opacity: 1;
            transform: translateY(0);
          }
        }
        
        .animate-fade-in-up {
          animation: fadeInUp 0.6s ease-out forwards;
          opacity: 0;
        }
        
        .animation-delay-100 { animation-delay: 0.1s; }
        .animation-delay-200 { animation-delay: 0.2s; }
        .animation-delay-300 { animation-delay: 0.3s; }
        .animation-delay-400 { animation-delay: 0.4s; }
        .animation-delay-500 { animation-delay: 0.5s; }
        .animation-delay-600 { animation-delay: 0.6s; }

        /* Extra small screens (xs) */
        @media (min-width: 480px) {
          .xs\\:grid-cols-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
          }
        }
      `}</style>
    </AuthenticatedLayout>
  );
};

export default Dashboard;