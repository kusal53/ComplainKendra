import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { ArrowLeft, Bell, CircleCheck, MessageSquare, FileText, Trash2 } from "lucide-react";
import Sidebar from "../components/Sidebar";
import { getNotifications, markNotificationsRead, clearNotifications, timeAgo } from "../lib/storage";

// One icon treatment across the app: violet-50 tile, violet-600 glyph.
const typeIcons = {
  status: CircleCheck,
  comment: MessageSquare,
  report: FileText,
};

function Notifications() {
  const navigate = useNavigate();
  const [notifications, setNotifications] = useState([]);
  const [unread, setUnread] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    let active = true;
    getNotifications()
      .then((data) => {
        if (!active) return;
        setNotifications(data.notifications);
        setUnread(data.unread);
      })
      .catch((err) => active && setError(err.message))
      .finally(() => active && setLoading(false));

    return () => {
      active = false;
    };
  }, []);

  async function handleMarkRead() {
    try {
      const data = await markNotificationsRead();
      setNotifications(data.notifications);
      setUnread(data.unread);
    } catch (err) {
      setError(err.message);
    }
  }

  async function handleClear() {
    try {
      const data = await clearNotifications();
      setNotifications(data.notifications);
      setUnread(data.unread);
    } catch (err) {
      setError(err.message);
    }
  }

  return (
    <div className="flex min-h-screen bg-gray-50">
      <Sidebar />

      <main className="flex-1 min-w-0 p-6 pb-24 md:pb-6">
        <div className="flex items-center justify-between gap-4 mb-6">
          <div className="flex items-center gap-4">
            <button onClick={() => navigate(-1)} aria-label="Go back" className="text-gray-700">
              <ArrowLeft size={20} />
            </button>
            <div>
              <h1 className="text-2xl font-bold text-gray-900">Notifications</h1>
              <p className="text-sm text-gray-400 mt-1">{unread > 0 ? `${unread} unread` : "You are all caught up"}</p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            {unread > 0 && (
              <button onClick={handleMarkRead} className="bg-purple-100 text-purple-700 text-sm font-semibold px-4 py-2 rounded-full hover:bg-purple-200">
                Mark all read
              </button>
            )}
            {notifications.length > 0 && (
              <button onClick={handleClear} aria-label="Clear notifications" className="w-9 h-9 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 hover:text-red-500">
                <Trash2 size={18} />
              </button>
            )}
          </div>
        </div>

        {error && <p className="text-sm text-red-500 mb-4">{error}</p>}

        {loading ? (
          <div className="bg-white border border-gray-100 rounded-2xl py-16 text-center">
            <p className="text-sm text-gray-400">Loading notifications...</p>
          </div>
        ) : notifications.length === 0 ? (
          <div className="bg-white border border-gray-100 rounded-2xl py-16 text-center">
            <div className="w-12 h-12 rounded-full bg-violet-50 flex items-center justify-center mx-auto mb-3">
              <Bell size={20} className="text-violet-600" />
            </div>
            <p className="text-sm font-medium text-gray-700">No notifications</p>
            <p className="text-xs text-gray-400 mt-1">Updates on your reports will appear here.</p>
          </div>
        ) : (
          <div className="bg-white rounded-2xl border border-gray-100 divide-y divide-gray-100">
            {notifications.map((n) => {
              const Icon = typeIcons[n.type] || FileText;
              return (
                <Link key={n.id} to={n.report_id ? `/comment/${n.report_id}` : "/dashboard"} className={`flex items-start gap-3 px-4 py-4 hover:bg-gray-50 ${n.read ? "" : "bg-violet-50/40"}`}>
                  <div className="w-9 h-9 rounded-lg bg-violet-50 text-violet-600 flex items-center justify-center shrink-0">
                    <Icon size={18} />
                  </div>
                  <div className="flex-1 min-w-0">
                    <p className="text-sm font-semibold text-gray-900">{n.title}</p>
                    <p className="text-xs text-gray-500 mt-0.5">{n.body}</p>
                    <p className="text-xs text-gray-400 mt-1">{timeAgo(n.created_at)}</p>
                  </div>
                  {!n.read && <span className="w-2 h-2 rounded-full bg-violet-600 mt-2 shrink-0" />}
                </Link>
              );
            })}
          </div>
        )}
      </main>
    </div>
  );
}

export default Notifications;
