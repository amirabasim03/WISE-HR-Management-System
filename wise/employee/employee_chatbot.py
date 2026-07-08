from flask import Flask, request, jsonify
from flask_cors import CORS
import mysql.connector
from mysql.connector import Error
import re
import os
from datetime import datetime
import requests

app = Flask(__name__)
CORS(app)

db_config = {
    "host": "localhost",
    "database": "WISE",
    "user": "root",
    "password": "",
    "charset": "utf8mb4"
}

# ─────────────────────────────────────────
# Database helpers
# ─────────────────────────────────────────

def get_db_connection():
    try:
        return mysql.connector.connect(**db_config)
    except Error:
        return None


def fetch_one(conn, query, params=()):
    try:
        cursor = conn.cursor(dictionary=True)
        cursor.execute(query, params)
        row = cursor.fetchone()
        cursor.close()
        return row
    except Error:
        return None


def fetch_value(conn, query, params=(), default=0):
    row = fetch_one(conn, query, params)
    if row:
        return list(row.values())[0]
    return default


# ─────────────────────────────────────────
# Text helpers
# ─────────────────────────────────────────

def normalize(text):
    if not text:
        return ""
    text = text.strip().lower()
    text = re.sub(r"\s+", " ", text)
    for old, new in {"أ": "ا", "إ": "ا", "آ": "ا", "ة": "ه", "ى": "ي"}.items():
        text = text.replace(old, new)
    return text


def has(text, *keywords):
    return any(k in text for k in keywords)


# ─────────────────────────────────────────
# Employee data
# ─────────────────────────────────────────

def get_name(conn, eid):
    row = fetch_one(conn,
        "SELECT first_name, last_name FROM EMPLOYEE WHERE employee_id = %s", (eid,))
    if not row:
        return "there"
    return f"{row.get('first_name','').strip()} {row.get('last_name','').strip()}".strip() or "there"


def get_employee_info(conn, eid):
    return fetch_one(conn,
        """SELECT e.first_name, e.last_name, e.email, e.phone, e.position, e.role,
                  d.department_name
           FROM EMPLOYEE e
           LEFT JOIN DEPARTMENT d ON e.department_id = d.department_id
           WHERE e.employee_id = %s""", (eid,))


def get_leave_stats(conn, eid):
    return fetch_one(conn,
        """SELECT
               COUNT(*) AS total,
               SUM(status='pending')  AS pending,
               SUM(status='approved') AS approved,
               SUM(status='rejected') AS rejected,
               SUM(status='cancelled') AS cancelled,
               COALESCE(SUM(CASE WHEN status='approved' THEN days_count END), 0) AS approved_days
           FROM LEAVE_REQUEST WHERE employee_id = %s""", (eid,)) or {}


def get_latest_leave(conn, eid):
    return fetch_one(conn,
        """SELECT leave_type, start_date, end_date, days_count, status, reason, created_date
           FROM LEAVE_REQUEST WHERE employee_id = %s
           ORDER BY created_date DESC LIMIT 1""", (eid,))


def get_training_stats(conn, eid):
    return fetch_one(conn,
        """SELECT
               COUNT(*) AS total,
               SUM(status='approved')   AS approved,
               SUM(status='completed')  AS completed,
               SUM(status='pending')    AS pending,
               SUM(status='rejected')   AS rejected,
               ROUND(AVG(final_score), 1)  AS avg_score,
               ROUND(AVG(final_rating), 1) AS avg_rating
           FROM ENROLLMENT WHERE employee_id = %s""", (eid,)) or {}


def get_latest_training(conn, eid):
    return fetch_one(conn,
        """SELECT tp.program_name, tp.start_date, tp.end_date, tp.status AS program_status,
                  e.status, e.enrollment_date, e.final_score, e.final_rating,
                  e.final_status, e.completion_date, e.attendance_rate
           FROM ENROLLMENT e
           JOIN TRAINING_PROGRAM tp ON e.training_id = tp.training_id
           WHERE e.employee_id = %s
           ORDER BY e.enrollment_date DESC LIMIT 1""", (eid,))


def get_cert_count(conn, eid):
    return fetch_value(conn,
        "SELECT COUNT(*) FROM CERTIFICATE WHERE employee_id = %s", (eid,), 0)


def get_latest_cert(conn, eid):
    return fetch_one(conn,
        """SELECT certificate_name, issuing_organization, issue_date, expiry_date, verification_code
           FROM CERTIFICATE WHERE employee_id = %s
           ORDER BY issue_date DESC LIMIT 1""", (eid,))


def get_all_certs(conn, eid):
    try:
        cursor = conn.cursor(dictionary=True)
        cursor.execute(
            """SELECT certificate_name, issuing_organization, issue_date, expiry_date
               FROM CERTIFICATE WHERE employee_id = %s
               ORDER BY issue_date DESC""", (eid,))
        rows = cursor.fetchall()
        cursor.close()
        return rows
    except Error:
        return []


def get_notifications(conn, eid, unread_only=False):
    try:
        cursor = conn.cursor(dictionary=True)
        q = "SELECT title, message, type, is_read, created_date FROM NOTIFICATION WHERE employee_id = %s"
        if unread_only:
            q += " AND is_read = 0"
        q += " ORDER BY created_date DESC LIMIT 5"
        cursor.execute(q, (eid,))
        rows = cursor.fetchall()
        cursor.close()
        return rows
    except Error:
        return []


def get_progress(conn, eid):
    try:
        cursor = conn.cursor(dictionary=True)
        cursor.execute(
            """SELECT tp.program_name, pt.milestone_title, pt.completion_percentage,
                      pt.score, pt.performance_status, pt.performance_rating, pt.last_updated
               FROM PROGRESS_TRACKING pt
               JOIN TRAINING_PROGRAM tp ON pt.training_id = tp.training_id
               WHERE pt.employee_id = %s
               ORDER BY pt.last_updated DESC LIMIT 5""", (eid,))
        rows = cursor.fetchall()
        cursor.close()
        return rows
    except Error:
        return []


def get_dept_info(conn, eid):
    return fetch_one(conn,
        """SELECT d.department_name, d.description,
                  COUNT(e2.employee_id) AS total_employees
           FROM EMPLOYEE e
           JOIN DEPARTMENT d ON e.department_id = d.department_id
           LEFT JOIN EMPLOYEE e2 ON e2.department_id = d.department_id
           WHERE e.employee_id = %s
           GROUP BY d.department_id""", (eid,))


# ─────────────────────────────────────────
# Intent detection
# ─────────────────────────────────────────

INTENTS = [
    ("greeting",          ["hello", "hi", "hey", "greetings", "welcome", "hi there", "peace", "salam", "morning", "evening"]),
    ("help",              ["help", "help me", "assistance", "support", "what can you do", "what are you capable of"]),
    ("my_info",           ["my info", "my profile", "my information", "my data", "my file", "about me", "my profile"]),
    ("dept_info",         ["my department", "my division", "department", "my dept", "department info"]),
    ("notifications",     ["notifications", "alerts", "my alerts", "my notifications", "announcements"]),
    ("progress",          ["my progress", "progress", "achievements", "milestone", "my achievements"]),
    ("latest_leave",      ["latest leave", "last leave", "most recent leave", "my last leave", "what is my last leave"]),
    ("leave",             ["leave", "leaves", "my leaves", "leave requests", "my leave requests"]),
    ("latest_training",   ["latest training", "last training", "most recent training", "my last training"]),
    ("training",          ["training", "trainings", "course", "program", "my trainings", "my courses", "my programs"]),
    ("all_certs",         ["all certificates", "list certificates", "show all my certificates", "every certificate", "all my certs"]),
    ("latest_cert",       ["latest certificate", "last certificate", "most recent certificate", "my last certificate"]),
    ("certificate",       ["certificate", "certificates", "cert", "my certificates", "my certs"]),
    ("overview",          ["dashboard", "summary", "overview", "summarize", "statistics", "my status", "status"]),
    ("navigation",        ["where", "page", "find", "how to find", "where is", "how to get to"]),
]


def detect_intent(message):
    msg = normalize(message)
    for intent, keywords in INTENTS:
        if has(msg, *keywords):
            return intent
    return "fallback"


# ─────────────────────────────────────────
# Formatting helpers
# ─────────────────────────────────────────

def fmt_date(val):
    if val is None:
        return "N/A"
    if isinstance(val, str):
        return val
    return str(val)


def fmt_num(val, decimals=0):
    if val is None:
        return "0"
    try:
        return str(round(float(val), decimals)) if decimals else str(int(float(val)))
    except Exception:
        return "0"


# ─────────────────────────────────────────
# Gemini AI – Fully Fixed Version
# ─────────────────────────────────────────

def ask_gemini(message):
    API_KEY = "AIzaSyAmLLIohwOTBRLZ68FVw0xuNGSkbL-VGTs"

    # Multiple strategies (endpoint + model) to maximize success
    strategies = [
    ("https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent", "gemini-2.5-flash"),
    ("https://generativelanguage.googleapis.com/v1/models/gemini-2.5-pro:generateContent", "gemini-2.5-pro"),
    ("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent", "gemini-2.5-flash"),
    ]

    for url, model_name in strategies:
        try:
            data = {
                "contents": [{
                    "parts": [{"text": message}]
                }]
            }
            response = requests.post(
                url,
                params={"key": API_KEY},
                json=data,
                timeout=15
            )

            if response.status_code == 200:
                result = response.json()
                # Extract text
                candidates = result.get("candidates", [])
                if candidates:
                    parts = candidates[0].get("content", {}).get("parts", [])
                    if parts and "text" in parts[0]:
                        return parts[0]["text"].strip()
            else:
                # Log error to terminal for debugging (not visible to user)
                print(f"[Gemini] Failed with {url} -> {response.status_code}: {response.text[:200]}")
                continue
        except Exception as e:
            print(f"[Gemini] Exception with {url}: {e}")
            continue

    # If all fail
    return "Sorry, I couldn't connect to the smart assistant right now. Please try again later or use direct commands (e.g., 'summary', 'my leaves', 'my trainings')."


# ─────────────────────────────────────────
# Response builder
# ─────────────────────────────────────────

def build_response(intent, conn, eid, message):
    name = get_name(conn, eid)

    if intent == "greeting":
        return {
            "response": (
                f"Hi {name} 👋\n"
                "I am your assistant in the WISE system. I can help you with:\n"
                "- Leave requests\n"
                "- Trainings and courses\n"
                "- Certificates\n"
                "- Career progress\n"
                "- Notifications"
            ),
            "suggestions": ["my leaves", "my trainings", "my certificates", "summary"]
        }

    if intent == "help":
        return {
            "response": (
                "I can help you with:\n"
                "📋 Leaves: my leaves / last leave\n"
                "🎓 Trainings: my trainings / last training\n"
                "🏅 Certificates: my certificates / last certificate / all my certificates\n"
                "📊 Account summary: summary\n"
                "🔔 Notifications: my notifications\n"
                "📈 Progress: my progress\n"
                "🏢 Department: my department\n"
                "👤 My personal info: my info"
            ),
            "suggestions": ["my leaves", "my trainings", "my certificates", "summary"]
        }

    if intent == "my_info":
        info = get_employee_info(conn, eid)
        if not info:
            return {"response": "I could not retrieve your data. Please verify your account.", "suggestions": ["summary", "help"]}
        return {
            "response": (
                f"👤 Your personal information:\n"
                f"- Name: {info.get('first_name','')} {info.get('last_name','')}\n"
                f"- Email: {info.get('email','N/A')}\n"
                f"- Phone: {info.get('phone','N/A')}\n"
                f"- Job title: {info.get('position','N/A')}\n"
                f"- Department: {info.get('department_name','N/A')}\n"
                f"- Role: {info.get('role','N/A')}"
            ),
            "suggestions": ["my department", "summary", "my leaves", "my trainings"]
        }

    if intent == "dept_info":
        dept = get_dept_info(conn, eid)
        if not dept:
            return {"response": "I could not retrieve your department information.", "suggestions": ["summary"]}
        return {
            "response": (
                f"🏢 Your department:\n"
                f"- Name: {dept.get('department_name','N/A')}\n"
                f"- Description: {dept.get('description','N/A')}\n"
                f"- Number of employees: {fmt_num(dept.get('total_employees'))}"
            ),
            "suggestions": ["my info", "summary", "help"]
        }

    if intent == "notifications":
        msg_n = normalize(message)
        unread_only = has(msg_n, "unread", "new", "latest")
        notifs = get_notifications(conn, eid, unread_only)
        if not notifs:
            return {"response": "No notifications at the moment.", "suggestions": ["summary", "my leaves"]}
        lines = ["🔔 Your latest notifications:"]
        for n in notifs:
            read_status = "✅" if n.get("is_read") else "🔵"
            lines.append(f"{read_status} [{n.get('type','info').upper()}] {n.get('title','')} - {n.get('message','')}")
        return {"response": "\n".join(lines), "suggestions": ["summary", "my leaves", "my trainings"]}

    if intent == "progress":
        records = get_progress(conn, eid)
        if not records:
            return {"response": "No progress records at the moment.", "suggestions": ["my trainings", "summary"]}
        lines = ["📈 Your latest progress records:"]
        for r in records:
            lines.append(
                f"- {r.get('program_name','N/A')} | "
                f"Milestone: {r.get('milestone_title') or 'N/A'} | "
                f"Completion: {fmt_num(r.get('completion_percentage'))}% | "
                f"Score: {fmt_num(r.get('score'))} | "
                f"Performance: {r.get('performance_status','N/A')}"
            )
        return {"response": "\n".join(lines), "suggestions": ["my trainings", "summary"]}

    if intent == "leave":
        s = get_leave_stats(conn, eid)
        return {
            "response": (
                "📋 Summary of your leave requests:\n"
                f"- Total requests: {fmt_num(s.get('total'))}\n"
                f"- Pending: {fmt_num(s.get('pending'))}\n"
                f"- Approved: {fmt_num(s.get('approved'))}\n"
                f"- Rejected: {fmt_num(s.get('rejected'))}\n"
                f"- Cancelled: {fmt_num(s.get('cancelled'))}\n"
                f"- Approved leave days: {fmt_num(s.get('approved_days'))}"
            ),
            "suggestions": ["last leave", "summary", "my trainings"]
        }

    if intent == "latest_leave":
        lv = get_latest_leave(conn, eid)
        if not lv:
            return {"response": "No leave requests yet.", "suggestions": ["my leaves", "summary"]}
        return {
            "response": (
                "📋 Latest leave request:\n"
                f"- Type: {lv.get('leave_type','N/A')}\n"
                f"- From: {fmt_date(lv.get('start_date'))}\n"
                f"- To: {fmt_date(lv.get('end_date'))}\n"
                f"- Number of days: {fmt_num(lv.get('days_count'))}\n"
                f"- Status: {lv.get('status','N/A')}\n"
                f"- Reason: {lv.get('reason') or 'N/A'}"
            ),
            "suggestions": ["my leaves", "summary", "help"]
        }

    if intent == "training":
        s = get_training_stats(conn, eid)
        return {
            "response": (
                "🎓 Summary of your trainings:\n"
                f"- Total enrollments: {fmt_num(s.get('total'))}\n"
                f"- Approved: {fmt_num(s.get('approved'))}\n"
                f"- Completed: {fmt_num(s.get('completed'))}\n"
                f"- Pending: {fmt_num(s.get('pending'))}\n"
                f"- Rejected: {fmt_num(s.get('rejected'))}\n"
                f"- Average score: {fmt_num(s.get('avg_score'), 1)}\n"
                f"- Average rating: {fmt_num(s.get('avg_rating'), 1)}/5"
            ),
            "suggestions": ["last training", "my progress", "my certificates", "summary"]
        }

    if intent == "latest_training":
        tr = get_latest_training(conn, eid)
        if not tr:
            return {"response": "No training records yet.", "suggestions": ["my trainings", "summary"]}
        return {
            "response": (
                "🎓 Latest training:\n"
                f"- Program: {tr.get('program_name','N/A')}\n"
                f"- Status: {tr.get('status','N/A')}\n"
                f"- Program start: {fmt_date(tr.get('start_date'))}\n"
                f"- Program end: {fmt_date(tr.get('end_date'))}\n"
                f"- Completion date: {fmt_date(tr.get('completion_date'))}\n"
                f"- Attendance rate: {fmt_num(tr.get('attendance_rate'))}%\n"
                f"- Final score: {fmt_num(tr.get('final_score'), 1) if tr.get('final_score') is not None else 'N/A'}\n"
                f"- Final rating: {fmt_num(tr.get('final_rating')) if tr.get('final_rating') is not None else 'N/A'}/5\n"
                f"- Performance level: {tr.get('final_status') or 'N/A'}"
            ),
            "suggestions": ["my trainings", "my progress", "my certificates", "summary"]
        }

    if intent == "all_certs":
        certs = get_all_certs(conn, eid)
        if not certs:
            return {"response": "No certificates in your profile yet.", "suggestions": ["my trainings", "summary"]}
        lines = [f"🏅 All your certificates ({len(certs)}):"]
        for c in certs:
            lines.append(
                f"- {c.get('certificate_name','N/A')} | "
                f"{c.get('issuing_organization','N/A')} | "
                f"Issue date: {fmt_date(c.get('issue_date'))} | "
                f"Expiry: {fmt_date(c.get('expiry_date'))}"
            )
        return {"response": "\n".join(lines), "suggestions": ["last certificate", "summary", "help"]}

    if intent == "certificate":
        total = get_cert_count(conn, eid)
        return {
            "response": f"🏅 You have {total} certificate(s) in your profile.",
            "suggestions": ["last certificate", "all my certificates", "my trainings", "summary"]
        }

    if intent == "latest_cert":
        cert = get_latest_cert(conn, eid)
        if not cert:
            return {"response": "No certificates in your profile yet.", "suggestions": ["my certificates", "summary"]}
        return {
            "response": (
                "🏅 Latest certificate you obtained:\n"
                f"- Name: {cert.get('certificate_name','N/A')}\n"
                f"- Issuing organization: {cert.get('issuing_organization','N/A')}\n"
                f"- Issue date: {fmt_date(cert.get('issue_date'))}\n"
                f"- Expiry date: {fmt_date(cert.get('expiry_date'))}\n"
                f"- Verification code: {cert.get('verification_code') or 'N/A'}"
            ),
            "suggestions": ["all my certificates", "my trainings", "summary"]
        }

    if intent == "overview":
        ls = get_leave_stats(conn, eid)
        ts = get_training_stats(conn, eid)
        cc = get_cert_count(conn, eid)
        notifs = get_notifications(conn, eid, unread_only=True)
        return {
            "response": (
                f"📊 Your WISE summary, {name}:\n\n"
                f"📋 Leaves:\n"
                f"  - Total: {fmt_num(ls.get('total'))} | Approved: {fmt_num(ls.get('approved'))} | Pending: {fmt_num(ls.get('pending'))}\n"
                f"  - Approved leave days: {fmt_num(ls.get('approved_days'))}\n\n"
                f"🎓 Trainings:\n"
                f"  - Total: {fmt_num(ts.get('total'))} | Completed: {fmt_num(ts.get('completed'))} | Pending: {fmt_num(ts.get('pending'))}\n"
                f"  - Average score: {fmt_num(ts.get('avg_score'), 1)}\n\n"
                f"🏅 Certificates: {cc}\n\n"
                f"🔔 Unread notifications: {len(notifs)}"
            ),
            "suggestions": ["my leaves", "my trainings", "my certificates", "my notifications"]
        }

    if intent == "navigation":
        msg_n = normalize(message)
        if has(msg_n, "leave", "leaves"):
            reply = "📋 You can access leave requests from the 'My Leaves' menu in the sidebar."
        elif has(msg_n, "training", "trainings", "course", "courses"):
            reply = "🎓 You can access your trainings from the 'My Trainings' menu in the sidebar."
        elif has(msg_n, "certificate", "certificates", "cert"):
            reply = "🏅 You can access your certificates from the 'My Certificates' menu in the sidebar."
        elif has(msg_n, "notification", "notifications", "alert", "alerts"):
            reply = "🔔 You can access your notifications from the bell icon at the top of the page."
        else:
            reply = "Tell me what you want to find (leaves / trainings / certificates / notifications) and I will guide you."
        return {"response": reply, "suggestions": ["where are my leaves?", "where are my trainings?", "where are my certificates?", "help"]}

    # Fallback => use Gemini AI
    ai_reply = ask_gemini(message)
    return {
        "response": ai_reply,
        "suggestions": ["summary", "my info", "help"]
    }


# ─────────────────────────────────────────
# API endpoint
# ─────────────────────────────────────────

@app.route("/chat", methods=["POST"])
def chat():
    data = request.get_json(silent=True) or {}
    message = (data.get("message") or "").strip()
    employee_id = data.get("employee_id")

    if not message:
        return jsonify({"error": "No message provided."}), 400
    if not employee_id:
        return jsonify({"error": "No employee_id provided."}), 400

    conn = get_db_connection()
    if not conn:
        return jsonify({"error": "Database connection failed. Check your MySQL server."}), 500

    try:
        intent = detect_intent(message)

        if intent == "fallback":
            ai_reply = ask_gemini(message)
            result = {
                "response": ai_reply,
                "suggestions": ["summary", "my info"]
            }
        else:
            result = build_response(intent, conn, employee_id, message)

        result["success"] = True
        result["intent"] = intent
        result["timestamp"] = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
        return jsonify(result)

    except Exception as e:
        return jsonify({"error": str(e)}), 500

@app.route("/health", methods=["GET"])
def health():
    conn = get_db_connection()
    if conn:
        conn.close()
        return jsonify({"status": "ok", "db": "connected"})
    return jsonify({"status": "error", "db": "disconnected"}), 500


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000, debug=True)