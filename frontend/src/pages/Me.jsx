import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { CheckCircle2, RefreshCw } from "lucide-react";
import {
  getSession,
  resendAccountVerification,
  trackEnrollment,
} from "../services/api";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

function enrollmentStatusVariant(status) {
  if (status === "approved") return "default";
  if (status === "rejected") return "destructive";
  return "secondary";
}

export default function Me() {
  const navigate = useNavigate();
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [statusLoading, setStatusLoading] = useState(false);
  const [enrollment, setEnrollment] = useState(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [resending, setResending] = useState(false);

  const loadEnrollment = async (email, lastName) => {
    if (!email || !lastName) {
      setEnrollment(null);
      return;
    }
    setStatusLoading(true);
    try {
      const res = await trackEnrollment({ email, last_name: lastName });
      const payload = res?.data?.data || null;
      setEnrollment(payload?.found === false ? null : payload);
    } catch (err) {
      console.error(err);
      setEnrollment(null);
    } finally {
      setStatusLoading(false);
    }
  };

  useEffect(() => {
    const init = async () => {
      try {
        const res = await getSession();
        const currentUser = res?.data?.data?.user;
        if (!currentUser) {
          navigate("/login");
          return;
        }
        if (currentUser.role === "admin") {
          navigate("/admin");
          return;
        }
        if (currentUser.role === "teacher") {
          navigate("/monitor");
          return;
        }
        setUser(currentUser);
        await loadEnrollment(currentUser.email, currentUser.last_name);
      } catch (err) {
        console.error(err);
        navigate("/login");
      } finally {
        setLoading(false);
      }
    };
    init();
  }, [navigate]);

  const handleResendAccountVerification = async () => {
    if (!user?.email) return;
    setResending(true);
    setError("");
    setNotice("");
    try {
      const res = await resendAccountVerification({ email: user.email });
      setNotice(res?.data?.message || "Verification email sent.");
    } catch (err) {
      console.error(err);
      setError(err?.response?.data?.error || "Failed to resend verification email.");
    } finally {
      setResending(false);
    }
  };

  if (loading) {
    return (
      <div className="container">
        <Card>
          <CardContent className="p-6 text-sm text-muted-foreground">
            Loading account...
          </CardContent>
        </Card>
      </div>
    );
  }

  return (
    <div className="container space-y-4">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <h2 className="text-2xl font-bold">Me</h2>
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

      <Card>
        <CardHeader>
          <CardTitle>Account Information</CardTitle>
        </CardHeader>
        <CardContent className="space-y-3 text-sm">
          <div>
            Name:{" "}
            <span className="font-medium">
              {user?.first_name} {user?.last_name}
            </span>
          </div>
          <div>
            Email: <span className="font-medium">{user?.email}</span>
          </div>
          <div>
            Verification:{" "}
            <Badge variant={user?.email_verified ? "default" : "secondary"}>
              {user?.email_verified ? "Verified" : "Not Verified"}
            </Badge>
          </div>

          {!user?.email_verified ? (
            <div className="space-y-2">
              <Alert variant="destructive">
                <AlertTitle>Email verification required</AlertTitle>
                <AlertDescription>
                  Verify your account email first before submitting enrollment.
                </AlertDescription>
              </Alert>
              <Button
                variant="outline"
                onClick={handleResendAccountVerification}
                disabled={resending}
              >
                {resending ? "Sending..." : "Resend Account Verification"}
              </Button>
            </div>
          ) : (
            <Button onClick={() => navigate("/enroll")}>Proceed to Enrollment</Button>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader className="flex flex-row items-center justify-between">
          <CardTitle>Your Enrollment</CardTitle>
          <Button
            size="sm"
            variant="outline"
            onClick={() => loadEnrollment(user?.email, user?.last_name)}
            disabled={statusLoading}
          >
            <RefreshCw className="mr-2 h-4 w-4" />
            {statusLoading ? "Refreshing..." : "Refresh"}
          </Button>
        </CardHeader>
        <CardContent>
          {!enrollment ? (
            <div className="text-sm text-muted-foreground">
              No enrollment record yet. Submit your enrollment form when ready.
            </div>
          ) : (
            <div className="space-y-2 text-sm">
              <div className="font-medium">
                {enrollment.first_name} {enrollment.last_name}
              </div>
              <div className="text-muted-foreground">
                Reference: {enrollment.reference_code || "Not available"}
              </div>
              <div className="text-muted-foreground">{enrollment.email}</div>
              <div className="text-muted-foreground">Strand: {enrollment.strand}</div>
              <div className="flex items-center gap-2">
                <Badge variant={enrollmentStatusVariant(enrollment.status)}>
                  {enrollment.status}
                </Badge>
                <Badge variant={enrollment.email_verified ? "default" : "secondary"}>
                  {enrollment.email_verified ? "Enrollment Email Verified" : "Enrollment Email Not Verified"}
                </Badge>
              </div>
              {enrollment.review_note && (
                <div className="rounded-md border border-border bg-background p-2 text-xs">
                  <div className="font-medium">Admin Note</div>
                  <div>{enrollment.review_note}</div>
                </div>
              )}
              {Array.isArray(enrollment.events) && enrollment.events.length > 0 && (
                <div className="rounded-md border border-border bg-background p-2 text-xs">
                  <div className="mb-1 font-medium">Timeline</div>
                  <div className="space-y-2">
                    {enrollment.events.map((event) => (
                      <div key={event.id}>
                        <div className="font-medium">{event.event_label}</div>
                        <div className="text-muted-foreground">
                          {event.created_at
                            ? new Date(event.created_at).toLocaleString()
                            : "Not available"}
                        </div>
                        {event.event_note && <div>{event.event_note}</div>}
                      </div>
                    ))}
                  </div>
                </div>
              )}
              {enrollment.status === "approved" && (
                <Alert>
                  <CheckCircle2 className="h-4 w-4" />
                  <AlertTitle>Approved</AlertTitle>
                  <AlertDescription>
                    Your enrollment has been approved. Check your email for next steps.
                  </AlertDescription>
                </Alert>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
