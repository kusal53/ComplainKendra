import { useEffect, useState } from "react";
import { BrowserRouter, Routes, Route, Navigate } from "react-router-dom";
import { loadSession, getUser, getPendingEmail } from "./lib/storage";
import RequireAuth from "./components/RequireAuth";
import Login from "./pages/Login";
import Signup from "./pages/Signup";
import VerifyEmail from "./pages/VerifyEmail";
import ForgotPassword from "./pages/ForgotPassword";
import Dashboard from "./pages/Dashboard";
import MyIssues from "./pages/MyIssues";
import NewReport from "./pages/NewReport";
import Comment from "./pages/Comment";
import Notifications from "./pages/Notifications";
import Profile from "./pages/Profile";
import AccountSettings from "./pages/AccountSettings";

// Where the app opens. A sign-up that was left waiting on its code picks up where it
// stopped rather than starting over at the sign-in form.
function landingPath() {
  if (getUser()) return "/dashboard";
  if (getPendingEmail()) return "/verify-email";
  return "/login";
}

function App() {
  const [ready, setReady] = useState(false);

  useEffect(() => {
    loadSession()
      .catch(() => {})
      .finally(() => setReady(true));
  }, []);

  if (!ready) return <div className="min-h-screen bg-gray-50" />;

  return (
    <BrowserRouter>
      <Routes>
        <Route path="/" element={<Navigate to={landingPath()} replace />} />
        <Route path="/login" element={<Login />} />
        <Route path="/signup" element={<Signup />} />
        <Route path="/verify-email" element={<VerifyEmail />} />
        <Route path="/forgotPassword" element={<ForgotPassword />} />

        <Route path="/dashboard" element={<RequireAuth><Dashboard /></RequireAuth>} />
        <Route path="/my-issues" element={<RequireAuth><MyIssues /></RequireAuth>} />
        <Route path="/newReport" element={<RequireAuth><NewReport /></RequireAuth>} />
        <Route path="/comment/:id" element={<RequireAuth><Comment /></RequireAuth>} />
        <Route path="/notifications" element={<RequireAuth><Notifications /></RequireAuth>} />
        <Route path="/profile" element={<RequireAuth><Profile /></RequireAuth>} />
        <Route path="/accountSetting" element={<RequireAuth><AccountSettings /></RequireAuth>} />

        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Routes>
    </BrowserRouter>
  );
}

export default App;
