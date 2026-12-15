<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MechanicMapping;
use App\Repository\MechanicMappingRepository;
use App\Service\ActionVerbs;
use App\Service\MechanicFamilyResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/api/admin/mechanic-mappings')]
class AdminMechanicMappingController extends AbstractController
{
    use CurrentUser;

    public function __construct(
        private readonly MechanicMappingRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly MechanicFamilyResolver $familyResolver,
    ) {
    }

    /**
     * Une seule liste mécanique -> verbe : les mécaniques « à classer » en tête (absentes de la table),
     * puis les classées, chacune avec le nombre de jeux touchés.
     */
    #[Route('', name: 'admin_mechanic_mappings_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $this->familyResolver->invalidateCache();
        $counts = $this->gameCounts();
        $mappings = $this->repository->findBy([], ['bggMechanic' => 'ASC']);

        $toClassify = [];
        foreach ($this->unmappedRows($counts) as $row) {
            $toClassify[] = [
                'id' => null,
                'bggMechanic' => $row['mechanic'],
                'action' => null,
                'attribute' => null,
                'toClassify' => true,
                'gameCount' => $row['game_count'],
            ];
        }

        $classified = array_map(static fn (MechanicMapping $m): array => [
            ...$m->jsonSerialize(),
            'toClassify' => false,
            'gameCount' => $counts[$m->getBggMechanic()] ?? 0,
        ], $mappings);

        return $this->json([
            'items' => [...$toClassify, ...$classified],
            'verbs' => $this->verbsPayload(),
            'attributes' => ActionVerbs::ATTRIBUTES,
        ]);
    }

    #[Route('', name: 'admin_mechanic_mappings_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        $error = $this->validate($data, true);
        if ($error) {
            return $this->json(['error' => $error], 422);
        }

        if ($this->repository->findOneBy(['bggMechanic' => trim($data['bggMechanic'])])) {
            return $this->json(['error' => 'Cette mécanique BGG existe déjà.'], 409);
        }

        $mapping = (new MechanicMapping())
            ->setBggMechanic(trim($data['bggMechanic']))
            ->setAction($data['action'] ?? null)
            ->setAttribute($data['attribute'] ?? null)
            ->setDescription(isset($data['description']) ? trim($data['description']) : null);

        $this->em->persist($mapping);
        $this->em->flush();
        $this->familyResolver->invalidateCache();

        return $this->json($mapping, 201);
    }

    /** Rejouable : deux PUT identiques laissent la même ligne (F04-S06). */
    #[Route('/{id}', name: 'admin_mechanic_mappings_update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $mapping = $this->repository->find($id);
        if (!$mapping) {
            return $this->json(['error' => 'Mapping introuvable.'], 404);
        }

        $data = json_decode($request->getContent(), true) ?? [];

        $error = $this->validate($data, false);
        if ($error) {
            return $this->json(['error' => $error], 422);
        }

        if (isset($data['bggMechanic'])) {
            $existing = $this->repository->findOneBy(['bggMechanic' => trim($data['bggMechanic'])]);
            if ($existing && $existing->getId() !== $id) {
                return $this->json(['error' => 'Cette mécanique BGG est déjà utilisée par un autre mapping.'], 409);
            }
            $mapping->setBggMechanic(trim($data['bggMechanic']));
        }

        // Le classement ne change que si le corps le porte : un PUT sur la seule description le laisse intact.
        if (\array_key_exists('action', $data) || \array_key_exists('attribute', $data)) {
            $mapping
                ->setAction($data['action'] ?? null)
                ->setAttribute($data['attribute'] ?? null);
        }
        if (\array_key_exists('description', $data)) {
            $mapping->setDescription(null === $data['description'] ? null : trim($data['description']));
        }

        $this->em->flush();
        $this->familyResolver->invalidateCache();

        return $this->json($mapping);
    }

    #[Route('/{id}', name: 'admin_mechanic_mappings_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $mapping = $this->repository->find($id);
        if (!$mapping) {
            return $this->json(['error' => 'Mapping introuvable.'], 404);
        }

        $this->em->remove($mapping);
        $this->em->flush();
        $this->familyResolver->invalidateCache();

        return $this->json(null, 204);
    }

    /** @return array<string, array{label: string, structurant: bool}> */
    private function verbsPayload(): array
    {
        $out = [];
        foreach (ActionVerbs::LABELS as $key => $label) {
            $out[$key] = ['label' => $label, 'structurant' => ActionVerbs::isStructurant($key)];
        }

        return $out;
    }

    private function validate(array $data, bool $requireMechanic): ?string
    {
        if ($requireMechanic && (!isset($data['bggMechanic']) || !\is_string($data['bggMechanic']) || '' === trim($data['bggMechanic']))) {
            return 'Le champ bggMechanic est requis.';
        }
        if (isset($data['bggMechanic']) && (!\is_string($data['bggMechanic']) || '' === trim($data['bggMechanic']))) {
            return 'Le champ bggMechanic est invalide.';
        }
        $action = $data['action'] ?? null;
        $attribute = $data['attribute'] ?? null;
        if (null !== $action && !ActionVerbs::isVerb(\is_string($action) ? $action : null)) {
            return 'Verbe d\'action invalide.';
        }
        if (null !== $attribute && !ActionVerbs::isAttribute(\is_string($attribute) ? $attribute : null)) {
            return 'Attribut invalide.';
        }
        if (null !== $action && null !== $attribute) {
            return 'Une mécanique porte un verbe ou un attribut, pas les deux.';
        }

        return null;
    }

    /** @return array<string, int> mécanique BGG => nombre de jeux qui la portent */
    private function gameCounts(): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative("
            SELECT sub.mechanic, COUNT(*) AS game_count
            FROM (
                SELECT json_array_elements_text(mechanics) AS mechanic
                FROM game
                WHERE mechanics::text != '[]'
            ) sub
            GROUP BY sub.mechanic
        ");

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['mechanic']] = (int) $row['game_count'];
        }

        return $counts;
    }

    /**
     * @param array<string, int> $counts
     *
     * @return list<array{mechanic: string, game_count: int}>
     */
    private function unmappedRows(array $counts): array
    {
        $known = $this->familyResolver->getMappings();
        $rows = [];
        foreach ($counts as $mechanic => $count) {
            if (!isset($known[$mechanic])) {
                $rows[] = ['mechanic' => $mechanic, 'game_count' => $count];
            }
        }
        usort($rows, static fn (array $a, array $b): int => $b['game_count'] <=> $a['game_count'] ?: strcmp($a['mechanic'], $b['mechanic']));

        return $rows;
    }

    #[Route('/unmapped', name: 'admin_mechanic_mappings_unmapped', methods: ['GET'])]
    public function unmapped(): JsonResponse
    {
        $this->familyResolver->invalidateCache();

        return $this->json($this->unmappedRows($this->gameCounts()));
    }

    #[Route('/recompute', name: 'admin_mechanic_mappings_recompute', methods: ['POST'])]
    public function recompute(): JsonResponse
    {
        // 177 000 jeux : bien au-delà des 30 s de max_execution_time (sinon le serveur renvoie une page HTML).
        set_time_limit(0);
        $this->familyResolver->invalidateCache();

        $conn = $this->em->getConnection();
        $batchSize = 200;
        $lastId = 0;
        $count = 0;

        while (true) {
            $rows = $conn->fetchAllAssociative(
                'SELECT id, mechanics FROM game WHERE id > ? ORDER BY id ASC LIMIT ?',
                [$lastId, $batchSize]
            );

            if (empty($rows)) {
                break;
            }

            $casesFamilies = [];
            $casesEngines = [];
            $paramsFamilies = [];
            $paramsEngines = [];
            $ids = [];

            foreach ($rows as $row) {
                $resolved = $this->familyResolver->resolve(json_decode($row['mechanics'], true) ?? []);

                $casesFamilies[] = 'WHEN id = ? THEN ?::jsonb';
                $paramsFamilies[] = $row['id'];
                $paramsFamilies[] = json_encode($resolved['families']);

                $casesEngines[] = 'WHEN id = ? THEN ?::jsonb';
                $paramsEngines[] = $row['id'];
                $paramsEngines[] = json_encode($resolved['detectedEngines']);

                $ids[] = $row['id'];
                ++$count;
            }

            $placeholders = implode(', ', array_fill(0, \count($ids), '?'));
            $conn->executeStatement(
                'UPDATE game SET
                    mechanic_families = CASE '.implode(' ', $casesFamilies).' END,
                    detected_engines  = CASE '.implode(' ', $casesEngines).' END
                WHERE id IN ('.$placeholders.')',
                array_merge($paramsFamilies, $paramsEngines, $ids)
            );

            $lastId = (int) end($ids);
        }

        return $this->json(['updated' => $count]);
    }
}
