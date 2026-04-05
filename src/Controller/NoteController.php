<?php

namespace App\Controller;

use App\Entity\Note;
use App\Repository\NoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use OpenApi\Attributes as OA;

#[Route('/note')]
#[OA\Tag(name: 'Заметки', description: 'Notes')] 
final class NoteController extends AbstractController
{
    public function __construct(
        private NoteRepository $noteRepository,
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private SerializerInterface $serializer
    ) {}

    #[Route(name: 'app_note_list', methods: ['GET'])]
    #[OA\Get(
        summary: 'Получить заметоки',
        description: 'Возвращает все заметки',
    )] 
    #[OA\Parameter(
        name: 'search',
        in: 'query',
        description: 'Поисковый запрос по заголовку и содержимому',
        schema: new OA\Schema(type: 'string')
    )] 
    #[OA\Parameter(
        name: 'sort',
        in: 'query',
        description: 'Поле сортировки',
        schema: new OA\Schema(type: 'string', enum: ['title', 'createdAt'])
    )] 
    #[OA\Parameter(
        name: 'order',
        in: 'query',
        description: 'Порядок сортировки',
        schema: new OA\Schema(type: 'string', enum: ['ASC', 'DESC'], default: 'ASC') 
    )] 
    #[OA\Response(
        response: 200,
        description: 'Успешный ответ',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(ref: new Model(type: Note::class, groups: ['note']))
        )
    )]
    public function index(Request $request): JsonResponse
    {
        $search = $request->query->get('search');
        $sort = $request->query->get('sort', 'createdAt');
        $order = $request->query->get('order', 'ASC');

        $qb = $this->noteRepository->createQueryBuilder('n');

        if ($search !== null && $search !== '') {
            $qb->andWhere('n.title LIKE :search OR n.content LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        if (in_array($sort, ['title', 'createdAt'])) {
            $qb->orderBy('n.' . $sort, $order);
        } else {
            $qb->orderBy('n.createdAt', 'ASC');
        }

        $notes = $qb->getQuery()->getResult();

        return $this->json($notes, Response::HTTP_OK, [], ['groups' => 'note']);
    }


    #[Route('/{id}', name: 'app_notes_show', methods: ['GET'])]
    #[OA\Get(
        summary: 'Получить заметку по айди',
        description: 'Возвращает заметку',
    )]
    #[OA\Response(
        response: 200,
        description: 'Успешный ответ',
        content: new OA\JsonContent(
            type: 'object',
            properties:[ new OA\Property(ref: new Model(type: Note::class, groups: ['note']))] 
        )
    )]
    public function show(int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);

        if (!$note) {
            throw new JsonResponse(['message' => 'Note not found'], 400);
        }

        return $this->json($note, Response::HTTP_OK, [], ['groups' => 'note']);
    }

    #[Route(name: 'app_notes_create', methods: ['POST'])]
    #[OA\Post(
        summary: 'Создать новую заметку',
        requestBody: new OA\RequestBody(
            required: true, 
            content: new OA\JsonContent(
                type: 'object',
                properties:[ new OA\Property(ref: new Model(type: Note::class, groups: ['note']))]     
            )
        )
    )]
    #[OA\Response(
        response: 201,
        description: 'Заметка создана',
        content: new OA\JsonContent(
            type: 'object',
            properties:[ new OA\Property(ref: new Model(type: Note::class, groups: ['note']))]     
        )
    )]
    #[OA\Response(
        response: 400,
        description: 'Ошибка',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'errors', type: 'object')
            ]
        )
    )]
    public function create(Request $request): JsonResponse
    {
        $note = $this->serializer->deserialize($request->getContent(), Note::class, 'json');

        $errors = $this->validator->validate($note, null, ['create']);
        if (count($errors) > 0) {
            return $this->json(['errors' => (string) $errors], Response::HTTP_BAD_REQUEST);
        }

        $this->entityManager->persist($note);
        $this->entityManager->flush();

        return $this->json($note, Response::HTTP_CREATED, [], ['groups' => 'note']);
    }

    #[Route('/{id}', name: 'app_notes_update', methods: ['PUT'])]
    #[OA\Put(
        summary: 'Обновить заметку',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: 'object',
                properties:[ new OA\Property(ref: new Model(type: Note::class, groups: ['note']))]     
            )
        )
    )]
    #[OA\Parameter(
        name: 'id',
        in: 'path',
        description: 'ID заметки',
        required: true,
        schema: new OA\Schema(type: 'integer')
    )]
    #[OA\Response(
        response: 200,
        description: 'Заметка обновлена',
        content: new OA\JsonContent(
            type: 'object',
            properties:[ new OA\Property(ref: new Model(type: Note::class, groups: ['note']))]     
        )
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);
        if (!$note) {
            throw new JsonResponse(['message' => 'Note not found'], 400);
        }

        $this->serializer->deserialize($request->getContent(), Note::class, 'json', [
            'object_to_populate' => $note, 
            'ignore_extra_attributes' => true, 
        ]);

        $errors = $this->validator->validate($note, null, ['update']);
        if (count($errors) > 0) {
            return $this->json(['errors' => (string) $errors], Response::HTTP_BAD_REQUEST);
        }

        $this->entityManager->flush();

        return $this->json($note, 204, [], ['groups' => 'note']);
    }


    #[Route('/{id}', name: 'app_notes_delete', methods: ['DELETE'])]
    #[OA\Delete(
        summary: 'Удалить заметку',
        description: 'Удаляет заметку',
    )]
    #[OA\Response(
        response: 400,
        description: 'Заметка не найдена',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'errors', type: 'object')
            ]
        )
    )]
    public function delete(int $id): JsonResponse
    {
        $note = $this->noteRepository->find($id);
        if (!$note) {
            throw new JsonResponse(['message' => 'Note not found'], 400);
        }

        $this->entityManager->remove($note);
        $this->entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}