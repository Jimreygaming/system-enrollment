import { useEffect, useMemo, useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { CheckCircle2, LoaderCircle, MailWarning, XCircle } from "lucide-react";
import { verifyEnrollmentEmail } from "../services/api";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";

function useToken() {
  const { search } = useLocation();
  return useMemo(() => new URLSearchParams(search).get("token") || "", [search]);
}

export default function VerifyEmail() {
  const navigate = useNavigate();
  const token = useToken();
  const lastRequestedTokenRef = useRef("");
  const [state, setState] = useState({
    loading: true,
    success: false,
    message: "",
  });

  useEffect(() => {
    const run = async () => {
      if (!token) {
        setState({
          loading: false,
          success: false,
          message: "Missing verification token.",
        });
        return;
      }

      // Prevent duplicate verification requests for the same token in React StrictMode.
      if (lastRequestedTokenRef.current === token) {
        return;
      }
      lastRequestedTokenRef.current = token;

      try {
        const res = await verifyEnrollmentEmail(token);
        setState({
          loading: false,
          success: true,
          message: res?.data?.message || "Email verified successfully.",
        });
      } catch (err) {
        console.error(err);
        setState({
          loading: false,
          success: false,
          message:
            err?.response?.data?.error ||
            "Verification failed. The link may be invalid or expired.",
        });
      }
    };

    run();
  }, [token]);

  return (
    <div className="container">
      <Card className="mx-auto max-w-xl">
        <CardHeader>
          <CardTitle className="text-center text-2xl">Email Verification</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {state.loading ? (
            <Alert>
              <LoaderCircle className="h-4 w-4 animate-spin" />
              <AlertTitle>Verifying...</AlertTitle>
              <AlertDescription>
                Please wait while we verify your enrollment email.
              </AlertDescription>
            </Alert>
          ) : state.success ? (
            <Alert>
              <CheckCircle2 className="h-4 w-4" />
              <AlertTitle>Verified</AlertTitle>
              <AlertDescription>{state.message}</AlertDescription>
            </Alert>
          ) : (
            <Alert variant="destructive">
              <XCircle className="h-4 w-4" />
              <AlertTitle>Verification Failed</AlertTitle>
              <AlertDescription>{state.message}</AlertDescription>
            </Alert>
          )}

          <div className="rounded-md border border-border bg-muted/20 p-4 text-sm text-muted-foreground">
            <div className="mb-2 flex items-center gap-2 font-medium text-foreground">
              <MailWarning className="h-4 w-4" />
              Next Step
            </div>
            <p>
              If your email is verified, admin can now approve your enrollment and
              you will receive approval notification in your email inbox on any
              device (phone, tablet, or desktop).
            </p>
          </div>

          <div className="flex justify-center gap-2">
            <Button variant="outline" onClick={() => navigate("/enroll")}>
              Back to Enrollment
            </Button>
            <Button onClick={() => navigate("/home")}>Go Home</Button>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
