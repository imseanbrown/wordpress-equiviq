import { createHash, createPublicKey, verify } from 'node:crypto';
import { createReadStream } from 'node:fs';
import { readFile, stat } from 'node:fs/promises';
import { basename } from 'node:path';

const repository = 'imseanbrown/wordpress-equiviq';
const [command, version, revision, archive, edKeyFile, pqKeyFile, ...extras] = process.argv.slice(2);

async function readSmall(file, limit) {
  if ((await stat(file)).size > limit) throw Error('Release metadata or key is too large');
  const contents = await readFile(file);
  if (contents.length > limit) throw Error('Release metadata or key is too large');
  return contents;
}

async function main() {
  if (!/^\d+\.\d+\.\d+$/.test(version ?? '') || !/^[0-9a-f]{40}$/.test(revision ?? '') || !archive || extras.length) {
    throw Error('Usage: public-release.mjs prepare VERSION COMMIT ARCHIVE | verify VERSION COMMIT ARCHIVE ED25519_PEM ML_DSA_65_PEM');
  }
  const filename = `equiviq-wordpress-${version}.zip`;
  if (basename(archive) !== filename || !(await stat(archive)).isFile()) throw Error('Unexpected release artifact');

  const hash = createHash('sha256');
  for await (const chunk of createReadStream(archive)) hash.update(chunk);
  const sha256 = hash.digest('hex');
  const statement = Buffer.from(JSON.stringify({
    type: 'equiviq-public-plugin-release-v1', repository, version, revision, filename, sha256,
  }) + '\n');

  if (command === 'prepare' && !edKeyFile && !pqKeyFile) {
    process.stdout.write(statement);
    return;
  }
  if (command !== 'verify' || !edKeyFile || !pqKeyFile) throw Error('A trusted public key for each signature is required');

  const name = archive + '.release.json';
  const [downloaded, edBytes, pqBytes, edSig, pqSig] = await Promise.all([
    readSmall(name, 8192), readSmall(edKeyFile, 8192), readSmall(pqKeyFile, 8192),
    readSmall(name + '.ed25519', 64), readSmall(name + '.mldsa65', 3309),
  ]);
  if (!statement.equals(downloaded)) throw Error('Signed statement does not match the downloaded archive and expected release');
  const ed = createPublicKey(edBytes);
  const pq = createPublicKey(pqBytes);
  if (ed.asymmetricKeyType !== 'ed25519' || pq.asymmetricKeyType !== 'ml-dsa-65') throw Error('Expected pinned Ed25519 and ML-DSA-65 public keys');
  if (edSig.length !== 64 || !verify(null, downloaded, ed, edSig) || pqSig.length !== 3309 || !verify(null, downloaded, pq, pqSig)) {
    throw Error('Both release signatures must be valid');
  }
  process.stdout.write(`Verified ${repository} ${version} (${sha256})\n`);
}

main().catch(error => {
  process.stderr.write(`${error.message}\n`);
  process.exitCode = 1;
});
