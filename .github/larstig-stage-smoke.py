"""Exercise the hosted test app with disposable teacher and pupil credentials."""
import hashlib
import http.cookiejar
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request

base = os.environ["STAGE_URL"]
password = os.environ["STAGE_PASSWORD"]

def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def get(client, route, fields=None):
    data = urllib.parse.urlencode(fields).encode() if fields is not None else None
    with client.open(base + route, data=data, timeout=25) as response:
        return response.geturl(), response.read().decode()

def status(client, route):
    try:
        with client.open(base + route, timeout=15) as response:
            return response.status
    except urllib.error.HTTPError as error:
        return error.code

def hidden(page, name):
    return re.search(r'name="' + name + r'" value="([^"]*)"',' '.join(page.split()))[1]

def action(http, route, page, name, **extra):
    return get(http, route, {"csrf_token":hidden(page,"csrf_token"),"action": name,**extra})

def step(http, route, page, name, choice=""):
    revision = hidden(page,"revision")
    request = hidden(page,"request")
    extra = {}
    if "preview=1" in route:
        extra["version"] = hidden(page,"version")
    return action(http,route,page,name,revision=revision,request=request,choice=choice,**extra)[1]

def enter(http):
    _, page = get(http,"/access.php",{"password":password})
    assert "Logga in" in page

def answer(page, label):
    raw = re.search(r'id="trail-question">([^<]+)</script>',page)[1]
    return next(choice["id"] for choice in json.loads(raw)["options"] if choice["label"] == label)

assert status(client(),"/index.php") == 403
assert status(client(),"/admin/larstig.php") == 403
teacher = client()
enter(teacher)
assert status(teacher,"/data/teachers.json") in (403,404)
assert status(teacher,"/.htaccess") in (403,404)
_, page = get(teacher,"/index.php")
_, page = get(teacher,"/index.php",{"csrf_token":hidden(page,"csrf_token"),"username":"larstigtest","password":hashlib.sha256(("teacher:"+password).encode()).hexdigest()[:24]})
_, page = get(teacher,"/admin/larstig.php")
document = {
    "schemaVersion":1,"title":"Hävarmen · driftprov","audience":"Årskurs 6",
    "learningGoals":["Jämför hävarmar."],"settings":{"repeatWrongAtEnd":False},
    "moments":[
        {"id":"start","label":"prepare","title":"Börja","blocks":[{"id":"intro","type":"introduction","body":"Läs och svara."}]},
        {"id":"work","label":"practice","title":"Prova","blocks":[{"id":"q","type":"question","source":{"kind":"inline","quizType":"fact","item":{"concept":"Vilken kraftarm kräver mindre kraft?","description":"Längre","wrong_options":["Kortare"]}}}]},
        {"id":"done","label":"finish","title":"Avsluta","blocks":[{"id":"finish","type":"conclusion","summary":"Du har jämfört avstånd.","nextAction":"Visa resultatet."}]}
    ]
}
url, page = action(teacher,"/admin/larstig.php",page,"save",document=json.dumps(document))
id = urllib.parse.parse_qs(urllib.parse.urlsplit(url).query)["id"][0]
admin = "/admin/larstig.php?id="+id
revision = hidden(page,"revision")
route = "/play/larstig.php?id="+id
preview = route+"&preview=1"
_, page = get(teacher,preview)
page = step(teacher,preview,page,"next")
page = step(teacher,preview,page,"answer",answer(page,"Längre"))
page = step(teacher,preview,page,"next")
page = step(teacher,preview,page,"next")
assert "Förhandsgranskningen är genomförd" in page
_, page = get(teacher,admin)
_, page = action(teacher,admin,page,"publish",revision=revision)
assert "Elevlänk" in page

def pupil(code):
    http = client()
    enter(http)
    login = "/student/?trail="+id
    _, page = get(http,login)
    get(http,login,{"csrf_token":hidden(page,"csrf_token"),"code":code,"pin":"4321"})
    return http

first = pupil("Blå Ek Vind")
_, page = get(first,route)
page = step(first,route,page,"next")
page = step(first,route,page,"answer",answer(page,"Längre"))
assert "Rätt svar" in page
resumed = pupil("Blå Ek Vind")
_, page = get(resumed,route)
assert "Rätt svar" in page
page = step(resumed,route,page,"next")
page = step(resumed,route,page,"next")
assert '>Färdig</h2>' in page
second = pupil("Röd Ek Vind")
_, page = get(second,route)
assert "Läs och svara." in page
print("PASS: staging gate, denied data access, teacher draft and preview, published trail, two pupil accounts, persisted answer after new login")
