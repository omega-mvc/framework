import os
import socket
import socketserver
import sys
import threading
from datetime import datetime

ROOT = os.path.abspath(sys.argv[1])
PORT = int(sys.argv[2]) if len(sys.argv) > 2 else 2121
os.makedirs(ROOT, exist_ok=True)


def local(path, cwd='/'):
    if not path:
        path = cwd
    if not path.startswith('/'):
        path = cwd.rstrip('/') + '/' + path
    p = os.path.normpath(os.path.join(ROOT, path.lstrip('/')))
    if p != ROOT and not p.startswith(ROOT + os.sep):
        p = ROOT
    return p


class Handler(socketserver.StreamRequestHandler):
    def setup(self):
        super().setup()
        self.cwd = '/'
        self.pasv = None
        self.data_sock = None
        self.rename_from = None
        self.user = ''
        self.special_cwd = 0

    def send(self, msg):
        self.wfile.write((msg + '\r\n').encode())
        self.wfile.flush()

    def data_socket(self):
        if self.data_sock is not None:
            sock = self.data_sock
            self.data_sock = None
            return sock
        if self.pasv is None:
            self.send('425 Use PASV or PORT first')
            return None
        sock, _ = self.pasv.accept()
        self.pasv.close()
        self.pasv = None
        return sock

    def listing(self, path, recursive=False):
        lines = []
        base = local(path, self.cwd)
        if self.user == 'onlyone':
            stamp = datetime.now()
            return ('-rw-r--r-- 1 owner group 5 %s %02d %s target.txt\r\n' % (
                stamp.strftime('%b'), stamp.day, stamp.strftime('%H:%M'))).encode()
        if self.user == 'seconditem':
            stamp = datetime.now()
            return ('-rw-r--r-- 1 owner group 5 %s %02d %s other.txt\r\n'
                    '-rw-r--r-- 1 owner group 5 %s %02d %s target.txt\r\n' % (
                        stamp.strftime('%b'), stamp.day, stamp.strftime('%H:%M'),
                        stamp.strftime('%b'), stamp.day, stamp.strftime('%H:%M'))).encode()

        def walk(directory, rel):
            if recursive and rel:
                lines.append('')
                lines.append('/' + rel + ':')
            try:
                names = sorted(os.listdir(directory))
            except OSError:
                return
            if self.user == 'blank':
                lines.append('')
            lines.append('total ' + str(len(names) + 2))
            if self.user == 'symlink':
                lines.append('lrwxrwxrwx 1 owner group 3 Nov 29 12:00 link -> tgt')
            entries = [('.', os.stat(directory), True), ('..', os.stat(os.path.dirname(directory)), True)] + [
                (n, os.stat(os.path.join(directory, n)), os.path.isdir(os.path.join(directory, n))) for n in names
            ]
            subdirs = []
            for name, st, isdir in entries:
                stamp = datetime.fromtimestamp(st.st_mtime)
                if self.user in ('dos', 'shortdos'):
                    lines.append('%s  %s  %s %s' % (
                        stamp.strftime('%m-%d-%y'), stamp.strftime('%I:%M%p'),
                        '<DIR>' if isdir else str(st.st_size), name))
                else:
                    perms = 'drwxr-xr-x' if isdir else '-rw-r--r--'
                    size = '0' if isdir else str(st.st_size)
                    lines.append('%s 1 owner group %s %s %02d %s %s' % (
                        perms, size, stamp.strftime('%b'), stamp.day,
                        stamp.strftime('%H:%M'), name))
                if isdir and recursive and name not in ('.', '..'):
                    subdirs.append((os.path.join(directory, name), (rel + '/' + name).strip('/')))
            if self.user == 'shortdos':
                lines.append('09-29-26  12:00PM  x')
            for full, child_rel in subdirs:
                walk(full, child_rel)

        walk(base, '')
        return ('\r\n'.join(lines) + '\r\n').encode()

    def handle(self):
        self.send('220 Fake FTP server ready')
        while True:
            raw = self.rfile.readline()
            if not raw:
                break
            line = raw.decode('utf-8', 'replace').rstrip('\r\n')
            if not line:
                continue
            cmd, _, arg = line.partition(' ')
            cmd = cmd.upper()
            arg = arg.strip()
            print(cmd, arg, file=sys.stderr, flush=True)
            if cmd in ('USER',):
                self.user = arg
                self.send('331 Password required')
            elif cmd in ('PASS', 'ACCT'):
                if self.user == 'bad':
                    self.send('530 Login incorrect')
                else:
                    self.send('230 Logged in')
            elif cmd in ('PWD', 'XPWD'):
                self.send('257 "%s" is the current directory' % self.cwd)
            elif cmd in ('TYPE', 'OPTS', 'FEAT', 'NOOP', 'SYST', 'MODE', 'STRU'):
                if cmd == 'SYST':
                    self.send('215 UNIX Type: L8')
                elif cmd == 'FEAT':
                    self.send('211-Features\r\n UTF8\r\n211 End')
                else:
                    self.send('200 OK')
            elif cmd in ('PASV',):
                if self.user == 'nopasv':
                    self.send('500 PASV not allowed')
                    continue
                s = socket.socket()
                s.bind(('127.0.0.1', 0))
                s.listen(1)
                port = s.getsockname()[1]
                self.pasv = s
                self.send('227 Entering Passive Mode (127,0,0,1,%d,%d)' % (port >> 8, port & 255))
            elif cmd in ('PORT',):
                parts = [int(x) for x in arg.split(',')]
                host = '.'.join(str(x) for x in parts[:4])
                port = parts[4] * 256 + parts[5]
                self.data_sock = socket.create_connection((host, port), timeout=5)
                self.send('200 PORT command successful')
            elif cmd in ('EPSV',):
                s = socket.socket()
                s.bind(('127.0.0.1', 0))
                s.listen(1)
                port = s.getsockname()[1]
                self.pasv = s
                self.send('229 Entering Extended Passive Mode (|||%d|)' % port)
            elif cmd in ('LIST', 'NLST', 'MLSD'):
                if self.user == 'badlist':
                    self.send('550 Listing failed')
                    continue
                target = arg
                for flag in ('-alR', '-al', '-la', '-l', '-a', '-R'):
                    if target.startswith(flag):
                        target = target[len(flag):].strip()
                recursive = 'R' in arg.split(' ', 1)[0]
                sock = self.data_socket()
                if sock is None:
                    continue
                self.send('150 Opening data connection')
                try:
                    sock.sendall(b'' if self.user == 'emptylist' else self.listing(target, recursive))
                finally:
                    sock.close()
                self.send('226 Transfer complete')
            elif cmd in ('CWD', 'XCWD'):
                if self.user == 'chdirfail' and arg == '/special':
                    self.special_cwd += 1
                path = local(arg, self.cwd)
                if self.user == 'chdirfail' and arg == '/special' and self.special_cwd > 2:
                    self.send('550 No such directory')
                elif os.path.isdir(path):
                    self.cwd = ('/' + arg.lstrip('/')) if arg.startswith('/') else os.path.normpath(self.cwd + '/' + arg)
                    self.send('250 Directory changed')
                else:
                    self.send('550 No such directory')
            elif cmd in ('MKD', 'XMKD'):
                path = local(arg, self.cwd)
                try:
                    os.mkdir(path)
                    self.send('257 "%s" created' % arg)
                except OSError:
                    self.send('550 Could not create directory')
            elif cmd in ('RMD', 'XRMD'):
                path = local(arg, self.cwd)
                try:
                    os.rmdir(path)
                    self.send('250 Directory removed')
                except OSError:
                    self.send('550 Could not remove directory')
            elif cmd == 'DELE':
                path = local(arg, self.cwd)
                try:
                    os.remove(path)
                    self.send('250 File deleted')
                except OSError:
                    self.send('550 Could not delete file')
            elif cmd == 'RNFR':
                self.rename_from = local(arg, self.cwd)
                self.send('350 Ready for RNTO')
            elif cmd == 'RNTO':
                try:
                    os.rename(self.rename_from, local(arg, self.cwd))
                    self.send('250 Renamed')
                except OSError:
                    self.send('550 Could not rename')
                self.rename_from = None
            elif cmd == 'RETR':
                sock = self.data_socket()
                if sock is None:
                    continue
                self.send('150 Opening data connection')
                try:
                    with open(local(arg, self.cwd), 'rb') as fh:
                        sock.sendall(fh.read())
                except OSError:
                    self.send('550 Could not open file')
                finally:
                    sock.close()
                self.send('226 Transfer complete')
            elif cmd == 'STOR':
                if 'failwrite' in arg:
                    self.send('550 Permission denied')
                    continue
                sock = self.data_socket()
                if sock is None:
                    continue
                self.send('150 Opening data connection')
                chunks = []
                while True:
                    chunk = sock.recv(8192)
                    if not chunk:
                        break
                    chunks.append(chunk)
                sock.close()
                try:
                    with open(local(arg, self.cwd), 'wb') as fh:
                        fh.write(b''.join(chunks))
                    self.send('226 Transfer complete')
                except OSError:
                    self.send('550 Could not write file')
            elif cmd == 'MDTM':
                if 'unsupported' in arg:
                    self.send('550 Not supported')
                    continue
                try:
                    st = os.stat(local(arg, self.cwd))
                    self.send('213 ' + datetime.fromtimestamp(st.st_mtime).strftime('%Y%m%d%H%M%S'))
                except OSError:
                    self.send('550 Could not get time')
            elif cmd == 'SIZE':
                try:
                    self.send('213 %d' % os.path.getsize(local(arg, self.cwd)))
                except OSError:
                    self.send('550 Could not get size')
            elif cmd == 'QUIT':
                self.send('221 Goodbye')
                break
            else:
                self.send('500 Unknown command')


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


with Server(('127.0.0.1', PORT), Handler) as server:
    server.serve_forever()
