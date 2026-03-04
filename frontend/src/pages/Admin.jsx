import { useEffect, useMemo, useState } from "react";
import {
  Download,
  LogOut,
  RefreshCw,
  Search,
  TrendingUp,
} from "lucide-react";
import { useNavigate } from "react-router-dom";
import {
  getSession,
  getAdminStats,
  getEnrollments,
  logout,
  updateStatus,
} from "../services/api";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";

const PAGE_SIZE = 8;

function toCsvValue(value) {
  if (value === null || value === undefined) return "";
  const str = String(value);
  if (str.includes('"') || str.includes(",") || str.includes("\n")) {
    return `"${str.replaceAll('"', '""')}"`;
  }
  return str;
}

function statusVariant(status) {
  if (status === "approved") return "default";
  if (status === "rejected") return "destructive";
  return "secondary";
}

function toSortOptions(sortBy) {
  if (sortBy === "oldest") return { sort_by: "created_at", sort_dir: "asc" };
  if (sortBy === "name") return { sort_by: "last_name", sort_dir: "asc" };
  if (sortBy === "strand") return { sort_by: "strand", sort_dir: "asc" };
  if (sortBy === "reference") return { sort_by: "reference_code", sort_dir: "asc" };
  return { sort_by: "created_at", sort_dir: "desc" };
}

function statValueByStrand(strands, key) {
  const item = strands.find((strand) => strand.strand === key);
  return item ? item.total : 0;
}

export default function Admin() {
  const [students, setStudents] = useState([]);
  const [query, setQuery] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [sortBy, setSortBy] = useState("latest");
  const [page, setPage] = useState(1);
  const [totalPages, setTotalPages] = useState(1);
  const [totalItems, setTotalItems] = useState(0);

  const [summary, setSummary] = useState({
    total: 0,
    pending: 0,
    approved: 0,
    rejected: 0,
    verified: 0,
    unverified: 0,
  });
  const [strandStats, setStrandStats] = useState([]);
  const [trend, setTrend] = useState([]);

  const [loading, setLoading] = useState(true);
  const [statsLoading, setStatsLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [updatingId, setUpdatingId] = useState(null);
  const [reviewNotes, setReviewNotes] = useState({});
  const [loggingOut, setLoggingOut] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [role, setRole] = useState("");

  const navigate = useNavigate();
  const isAdmin = role === "admin";

  const fetchRows = async ({ silent = false } = {}) => {
    if (!silent) setLoading(true);
    setError("");

    try {
      const sort = toSortOptions(sortBy);
      const res = await getEnrollments({
        page,
        page_size: PAGE_SIZE,
        query,
        status: statusFilter,
        ...sort,
      });

      const payload = res?.data?.data ?? {};
      const rows = Array.isArray(payload.rows) ? payload.rows : [];
      setStudents(rows);
      setReviewNotes((prev) => {
        const next = { ...prev };
        rows.forEach((row) => {
          if (next[row.id] === undefined) {
            next[row.id] = row.review_note || "";
          }
        });
        return next;
      });
      setTotalPages(payload?.pagination?.total_pages || 1);
      setTotalItems(payload?.pagination?.total || 0);

      if (payload.summary) {
        setSummary({
          total: payload.summary.total || 0,
          pending: payload.summary.pending || 0,
          approved: payload.summary.approved || 0,
          rejected: payload.summary.rejected || 0,
          verified: payload.summary.verified || 0,
          unverified: payload.summary.unverified || 0,
        });
      }
    } catch (err) {
      console.error(err);
      if (err?.response?.status === 401) {
        navigate("/login");
        return;
      }
      setError(err?.response?.data?.error || "Failed to load enrollments.");
    } finally {
      if (!silent) setLoading(false);
    }
  };

  const fetchStats = async ({ silent = false } = {}) => {
    if (!silent) setStatsLoading(true);

    try {
      const statsRes = await getAdminStats();
      const payload = statsRes?.data?.data ?? {};
      const summaryData = payload.summary || {};

      setSummary((prev) => ({
        total: summaryData.total ?? prev.total,
        pending: summaryData.pending ?? prev.pending,
        approved: summaryData.approved ?? prev.approved,
        rejected: summaryData.rejected ?? prev.rejected,
        verified: summaryData.verified ?? prev.verified,
        unverified: summaryData.unverified ?? prev.unverified,
      }));

      setStrandStats(Array.isArray(payload.by_strand) ? payload.by_strand : []);
      setTrend(Array.isArray(payload.daily_trend) ? payload.daily_trend : []);
    } catch (err) {
      console.error(err);
      if (err?.response?.status === 401) {
        navigate("/login");
        return;
      }
    } finally {
      if (!silent) setStatsLoading(false);
    }
  };

  const refreshAll = async () => {
    setRefreshing(true);
    await Promise.all([fetchRows({ silent: true }), fetchStats({ silent: true })]);
    setRefreshing(false);
  };

  useEffect(() => {
    const init = async () => {
      try {
        const session = await getSession();
        const currentRole = session?.data?.data?.user?.role;
        if (!currentRole) {
          navigate("/login");
          return;
        }
        if (currentRole === "student") {
          navigate("/home");
          return;
        }
        setRole(currentRole);
      } catch (err) {
        if (err?.response?.status === 401) {
          navigate("/login");
          return;
        }
        navigate("/login");
        return;
      }
      await Promise.all([fetchRows(), fetchStats()]);
    };
    init();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [navigate]);

  useEffect(() => {
    fetchRows({ silent: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page, sortBy, statusFilter]);

  useEffect(() => {
    const timer = setTimeout(() => {
      setPage(1);
      fetchRows({ silent: true });
    }, 250);
    return () => clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [query]);

  const statCards = useMemo(
    () => [
      { label: "Total", value: summary.total },
      { label: "Pending", value: summary.pending },
      { label: "Approved", value: summary.approved },
      { label: "Rejected", value: summary.rejected },
      { label: "Verified", value: summary.verified },
      { label: "STEM", value: statValueByStrand(strandStats, "STEM") },
      { label: "ABM", value: statValueByStrand(strandStats, "ABM") },
      { label: "HUMSS", value: statValueByStrand(strandStats, "HUMSS") },
    ],
    [summary, strandStats],
  );

  const handleStatus = async (id, status) => {
    if (!isAdmin) return;
    const note = (reviewNotes[id] || "").trim();
    if (status === "rejected" && note.length < 8) {
      setError("Rejection requires a clear reason (minimum 8 characters).");
      return;
    }

    setNotice("");
    setError("");
    setUpdatingId(id);

    try {
      const res = await updateStatus({ id, status, note });
      const message = res?.data?.message || res?.data?.data?.message;
      setNotice(message || "Status updated.");
      await Promise.all([fetchRows({ silent: true }), fetchStats({ silent: true })]);
    } catch (err) {
      console.error(err);
      if (err?.response?.status === 401 || err?.response?.status === 403) {
        if (err?.response?.status === 401) {
          navigate("/login");
          return;
        }
        setError("Only admin can approve or reject enrollments.");
        return;
      }
      setError(err?.response?.data?.error || "Failed to update status.");
    } finally {
      setUpdatingId(null);
    }
  };

  const handleExportCsv = async () => {
    setError("");
    setNotice("");

    try {
      const sort = toSortOptions(sortBy);
      const res = await getEnrollments({
        page: 1,
        page_size: 5000,
        query,
        status: statusFilter,
        ...sort,
      });

      const rows = res?.data?.data?.rows || [];
      if (rows.length === 0) {
        setNotice("No records to export.");
        return;
      }

      const headers = [
        "ID",
        "Reference Code",
        "First Name",
        "Last Name",
        "Email",
        "Strand",
        "Status",
        "Review Note",
        "Created At",
      ];
      const csvRows = rows.map((s) => [
        s.id,
        s.reference_code || "",
        s.first_name,
        s.last_name,
        s.email,
        s.strand,
        s.status,
        s.review_note || "",
        s.created_at,
      ]);

      const csv = [headers, ...csvRows]
        .map((row) => row.map(toCsvValue).join(","))
        .join("\n");

      const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `enrollments-${new Date().toISOString().slice(0, 10)}.csv`;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      URL.revokeObjectURL(url);

      setNotice("CSV exported.");
    } catch (err) {
      console.error(err);
      setError(err?.response?.data?.error || "Failed to export CSV.");
    }
  };

  const handleLogout = async () => {
    setLoggingOut(true);
    setError("");

    try {
      await logout();
      navigate("/login");
    } catch (err) {
      console.error(err);
      setError(err?.response?.data?.error || "Failed to logout.");
    } finally {
      setLoggingOut(false);
    }
  };

  return (
    <div className="container space-y-4">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 className="text-2xl font-bold tracking-tight">
          {isAdmin ? "Admin Dashboard" : "Teacher Monitoring Dashboard"}
        </h2>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="outline"
            onClick={refreshAll}
            disabled={refreshing || loading || statsLoading}
          >
            <RefreshCw className="mr-2 h-4 w-4" />
            {refreshing ? "Refreshing..." : "Refresh"}
          </Button>
          <Button variant="outline" onClick={handleLogout} disabled={loggingOut}>
            <LogOut className="mr-2 h-4 w-4" />
            {loggingOut ? "Logging out..." : "Logout"}
          </Button>
        </div>
      </div>

      {error && (
        <Alert variant="destructive">
          <AlertTitle>Error</AlertTitle>
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}
      {notice && (
        <Alert>
          <AlertTitle>Notice</AlertTitle>
          <AlertDescription>{notice}</AlertDescription>
        </Alert>
      )}

      <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
        {statCards.map((item) => (
          <Card key={item.label}>
            <CardHeader className="space-y-0 pb-2">
              <CardTitle className="text-xs font-medium text-muted-foreground">
                {item.label}
              </CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{item.value}</div>
            </CardContent>
          </Card>
        ))}
      </div>

      <Card>
        <CardContent className="grid gap-3 p-4 md:grid-cols-4">
          <div className="relative md:col-span-2">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <Input
              className="pl-9"
              placeholder="Search by reference, name, email, strand, status..."
              value={query}
              onChange={(e) => setQuery(e.target.value)}
            />
          </div>

          <select
            className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-sm"
            value={statusFilter}
            onChange={(e) => {
              setPage(1);
              setStatusFilter(e.target.value);
            }}
          >
            <option value="all">All Statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>

          <div className="flex gap-2">
            <select
              className="h-9 flex-1 rounded-md border border-input bg-background px-3 text-sm shadow-sm"
              value={sortBy}
              onChange={(e) => {
                setPage(1);
                setSortBy(e.target.value);
              }}
            >
              <option value="latest">Latest</option>
              <option value="oldest">Oldest</option>
              <option value="name">Name (A-Z)</option>
              <option value="strand">Strand (A-Z)</option>
              <option value="reference">Reference Code</option>
            </select>
            {isAdmin && (
              <Button variant="secondary" onClick={handleExportCsv}>
                <Download className="mr-2 h-4 w-4" />
                CSV
              </Button>
            )}
          </div>
        </CardContent>
      </Card>

      {trend.length > 0 && (
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-base">
              <div className="flex items-center gap-2">
                <TrendingUp className="h-4 w-4" />
                Last 14 Days Trend
              </div>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
              {trend.map((item) => (
                <div
                  key={item.day}
                  className="rounded-md border border-border bg-muted/30 px-3 py-2 text-sm"
                >
                  <div className="text-xs text-muted-foreground">{item.day}</div>
                  <div className="font-semibold">{item.total} submissions</div>
                </div>
              ))}
            </div>
          </CardContent>
        </Card>
      )}

      {loading ? (
        <Card>
          <CardContent className="p-6 text-sm text-muted-foreground">
            Loading enrollments...
          </CardContent>
        </Card>
      ) : students.length === 0 ? (
        <Card>
          <CardContent className="p-6 text-sm text-muted-foreground">
            No enrollments found for this filter.
          </CardContent>
        </Card>
      ) : (
        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          {students.map((student) => (
            <Card key={student.id}>
              <CardContent className="space-y-4 p-4">
                <div className="flex items-start gap-3">
                  <div className="h-16 w-16 overflow-hidden rounded-md bg-muted">
                    {student.photo ? (
                      <img
                        src={`http://localhost/system-enrollment/backend/uploads/${encodeURIComponent(student.photo)}`}
                        alt={`${student.first_name} ${student.last_name}`}
                        className="h-full w-full object-cover"
                      />
                    ) : (
                      <div className="flex h-full w-full items-center justify-center text-xs text-muted-foreground">
                        No photo
                      </div>
                    )}
                  </div>
                  <div className="space-y-1 text-sm">
                    <div className="font-semibold">
                      {student.first_name} {student.last_name}
                    </div>
                    <div className="text-xs text-muted-foreground">
                      Ref: {student.reference_code || "Not available"}
                    </div>
                    <div className="text-muted-foreground">{student.email}</div>
                    <div className="text-muted-foreground">
                      Strand: <span className="font-medium">{student.strand}</span>
                    </div>
                    <Badge variant={student.email_verified ? "default" : "secondary"}>
                      {student.email_verified ? "Email Verified" : "Unverified Email"}
                    </Badge>
                    <Badge variant={statusVariant(student.status || "pending")}>
                      {student.status || "pending"}
                    </Badge>
                  </div>
                </div>

                <div className="text-xs text-muted-foreground">
                  Registered{" "}
                  {student.created_at
                    ? new Date(student.created_at).toLocaleString()
                    : "Not available"}
                </div>
                {student.review_note && (
                  <div className="rounded-md border border-border bg-muted/30 p-2 text-xs">
                    <div className="font-medium">Latest Review Note</div>
                    <div>{student.review_note}</div>
                  </div>
                )}

                {isAdmin ? (
                  <div className="space-y-2">
                    <textarea
                      className="min-h-[64px] w-full rounded-md border border-input bg-background px-3 py-2 text-xs shadow-sm"
                      value={reviewNotes[student.id] || ""}
                      onChange={(e) =>
                        setReviewNotes((prev) => ({ ...prev, [student.id]: e.target.value }))
                      }
                      placeholder="Admin review note (required for rejection)"
                    />
                    <div className="flex flex-wrap gap-2">
                    <Button
                      size="sm"
                      onClick={() => handleStatus(student.id, "approved")}
                      disabled={updatingId === student.id || !student.email_verified}
                      title={
                        student.email_verified
                          ? "Approve enrollment"
                          : "Email must be verified before approval"
                      }
                    >
                      Approve
                    </Button>
                  <Button
                    size="sm"
                    variant="secondary"
                    onClick={() => handleStatus(student.id, "pending")}
                    disabled={updatingId === student.id}
                  >
                    Pending
                  </Button>
                  <Button
                    size="sm"
                    variant="destructive"
                    onClick={() => handleStatus(student.id, "rejected")}
                    disabled={updatingId === student.id}
                  >
                    Reject
                  </Button>
                    </div>
                  </div>
                ) : (
                  <div className="text-xs text-muted-foreground">
                    Monitoring only. Approval actions are admin-only.
                  </div>
                )}
              </CardContent>
            </Card>
          ))}
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="text-sm text-muted-foreground">
          Showing {students.length} of {totalItems} records
        </div>
        <div className="flex flex-wrap items-center justify-end gap-2">
          <Button
            variant="outline"
            size="sm"
            onClick={() => setPage((p) => Math.max(1, p - 1))}
            disabled={page <= 1}
          >
            Previous
          </Button>
          <div className="px-2 text-sm text-muted-foreground">
            Page {page} of {totalPages}
          </div>
          <Button
            variant="outline"
            size="sm"
            onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
            disabled={page >= totalPages}
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  );
}
